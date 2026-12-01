<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Media\Media;
use Modules\Core\Media\PurgeExpiredMedia;
use Modules\Core\Tabular\TableFormat;
use Modules\Partners\Actions\DiscardLocationImport;
use Modules\Partners\Actions\MapLocationImport;
use Modules\Partners\Actions\SaveLocationImport;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadLocationImport;
use Modules\Partners\Enums\LocationImportStatus;
use Modules\Partners\Enums\LocationRowOutcome;
use Modules\Partners\Locations\LocationColumnGuesser;
use Modules\Partners\Locations\LocationMapping;
use Modules\Partners\Locations\LocationPreview;
use Modules\Partners\Models\LocationImport;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Panels\Partner\Resources\LocationResource;
use Modules\Partners\Support\PartnerRoles;
use Tests\Support\Xlsx;

beforeEach(function () {
    Storage::fake('local');
});

function importPartner(string $status = 'draft'): Partner
{
    $partner = test()->partner(['trading_name' => 'Adebayo Stores'], $status);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner->refresh();
}

/**
 * Two locations the partner already has: Ikeja (reference IKJ-01) and Yaba (no reference).
 */
function importExisting(Partner $partner): PartnerLocation
{
    PartnerLocation::factory()->create([
        'partner_id' => $partner->id, 'name' => 'Adebayo Stores Yaba', 'address' => '3 Herbert Macaulay Way, Yaba', 'state' => 'LA',
        'hours' => ['mon' => [['08:00', '18:00']]], 'external_ref' => null,
    ]);

    return PartnerLocation::factory()->create([
        'partner_id' => $partner->id, 'name' => 'Adebayo Stores Ikeja', 'address' => '12 Allen Avenue, Ikeja', 'state' => 'LA',
        'lga' => 'Ikeja', 'hours' => ['mon' => [['08:00', '18:00']]], 'external_ref' => 'IKJ-01',
    ]);
}

/**
 * @param  list<list<string>>  $rows
 */
function importCsv(array $rows, string $name = 'shops.csv'): UploadedFile
{
    $handle = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }
    rewind($handle);

    return UploadedFile::fake()->createWithContent($name, (string) stream_get_contents($handle));
}

/**
 * @return list<string>
 */
function importHeader(): array
{
    return ['Branch', 'Street address', 'State', 'LGA', 'Brand', 'Telephone', 'Lat', 'Lng', 'Opening hours', 'Ref'];
}

/**
 * One file with a row of every kind: rows 2, 14 and 15 are new, 3 updates IKJ-01, 4 and 5 are
 * already listed (an existing location; row 2 again), 6 to 13 each have one problem.
 *
 * @return list<list<string>>
 */
function importRows(): array
{
    return [
        importHeader(),
        ['Adebayo Stores Lekki', '5 Admiralty Way, Lekki', 'Lagos State', 'Eti-Osa', 'adebayo stores', '0803 412 7756', '6.43', '3.47', 'Mon-Fri 08:00-18:00; Sat 9am-2pm; Sun closed', 'LEK-01'],
        ['Adebayo Stores Ikeja', '12 Allen Avenue, Ikeja', 'LA', '', '', '', '', '', 'Mon-Sat 08:00-20:00', 'IKJ-01'],
        ['Adebayo Stores Yaba', '3 Herbert Macaulay Way, Yaba', 'lagos', '', '', '', '', '', '', ''],
        ['adebayo stores lekki', '5 Admiralty Way Lekki', 'LA', '', '', '', '', '', '', ''],
        ['', '9 Awolowo Road, Ikoyi', 'LA', '', '', '', '', '', '', ''],
        ['Adebayo Stores Ikoyi', '', 'LA', '', '', '', '', '', '', ''],
        ['Adebayo Stores Atlantis', '1 Sea Road', 'Atlantis', '', '', '', '', '', '', ''],
        ['Adebayo Stores Ajah', '2 Ajah Road', 'LA', '', 'Other Brand', '', '', '', '', ''],
        ['Adebayo Stores Surulere', '4 Bode Thomas Street', 'LA', '', '', '12345', '', '', '', ''],
        ['Adebayo Stores London', '10 Downing Street', 'LA', '', '', '', '51.5', '-0.1', '', ''],
        ['Adebayo Stores Festac', '7 Festac Road', 'LA', '', '', '', '', '', 'whenever we like', ''],
        ['Adebayo Stores Ikorodu', '8 Ikorodu Road', 'LA', str_repeat('a', 81), '', '', '', '', '', ''],
        ['Adebayo Stores Wuse', '14 Aminu Kano Crescent, Wuse 2', 'FCT', '', '', '', '', '', 'Mon-Fri 09:00-17:00', ''],
        ['Adebayo Stores Garki', '22 Ahmadu Bello Way, Garki', 'Abuja', '', '', '', '', '', '', ''],
    ];
}

function importUrl(string $name, Partner $partner, ?LocationImport $import = null): string
{
    return route('filament.partner.partners.locations.'.$name, array_filter(['tenant' => $partner->ulid, 'import' => $import?->ulid]));
}

function importLatest(Partner $partner): LocationImport
{
    return LocationImport::query()->where('partner_id', $partner->id)->latest('id')->firstOrFail();
}

function importRefusal(Closure $call, string $key = 'file'): string
{
    try {
        $call();
    } catch (ValidationException $e) {
        return (string) ($e->errors()[$key][0] ?? '');
    }

    return 'not refused';
}

it('uploads, maps, previews and saves a CSV file as plain posts', function () {
    $partner = importPartner();
    $ikeja = importExisting($partner);
    $this->asPartnerUser($partner);

    $this->get(LocationResource::getUrl('index'))->assertOk()
        ->assertSee('Import from a file')
        ->assertSee(LocationResource::getUrl('import'), false)
        ->assertSee(route('filament.partner.partners.locations.export', ['tenant' => $partner->ulid]), false);

    $this->get(LocationResource::getUrl('import'))->assertOk()
        ->assertSee('Import locations')
        ->assertSee('<form method="post" action="'.importUrl('import', $partner).'" enctype="multipart/form-data"', false)
        ->assertSee('data-help="partners.portal.locations.import"', false)
        ->assertDontSee('wire:submit', false);

    $this->post(importUrl('import', $partner), ['file' => importCsv(importRows()), 'has_header' => '1'])
        ->assertRedirect(LocationResource::getUrl('import-map', ['import' => importLatest($partner)->ulid]));

    $import = importLatest($partner);
    expect($import->status)->toBe(LocationImportStatus::Uploaded)
        ->and($import->format)->toBe(TableFormat::Csv)
        ->and($import->row_count)->toBe(14)
        ->and($import->created_by_user_id)->not->toBeNull()
        ->and($import->media->purpose)->toBe('location_import');

    // The map page guesses every column from the header row, and posts a plain form.
    $this->get(LocationResource::getUrl('import-map', ['import' => $import->ulid]))->assertOk()
        ->assertSee('Match your columns')
        ->assertSee('<form method="post" action="'.importUrl('import.map', $partner, $import).'"', false)
        ->assertSee('data-help="partners.portal.locations.map"', false)
        ->assertSee('Adebayo Stores Lekki')
        ->assertSee('<option value="0" selected', false);

    $columns = ['name' => '0', 'address' => '1', 'state' => '2', 'lga' => '3', 'brand' => '4', 'phone' => '5',
        'latitude' => '6', 'longitude' => '7', 'hours' => '8', 'reference' => '9'];
    $this->post(importUrl('import.map', $partner, $import), ['columns' => $columns])
        ->assertRedirect(LocationResource::getUrl('import-preview', ['import' => $import->ulid]));
    expect($import->refresh()->status)->toBe(LocationImportStatus::Mapped);

    $this->get(LocationResource::getUrl('import-preview', ['import' => $import->ulid]))->assertOk()
        ->assertSee('Check before saving')
        ->assertSee('3 new · 1 update · 2 already listed · 8 with problems')
        ->assertSee('Showing 14 of 14 rows.')
        ->assertSee('Save 4 locations')
        ->assertSee('Brand not found. Add it on the Brands page first.')
        ->assertSee('data-help="partners.portal.locations.preview"', false)
        ->assertSee('<form method="post" action="'.importUrl('import.save', $partner, $import).'"', false)
        ->assertSee('<form method="post" action="'.importUrl('import.discard', $partner, $import).'"', false);

    $this->post(importUrl('import.save', $partner, $import))->assertRedirect(LocationResource::getUrl('index'));

    $import->refresh();
    expect($import->status)->toBe(LocationImportStatus::Saved)
        ->and([$import->created_count, $import->updated_count, $import->skipped_count])->toBe([3, 1, 10])
        ->and($import->saved_at)->not->toBeNull()
        ->and($import->media->expires_at->isFuture())->toBeFalse();

    $lekki = PartnerLocation::query()->where('partner_id', $partner->id)->where('external_ref', 'LEK-01')->sole();
    expect($lekki->name)->toBe('Adebayo Stores Lekki')
        ->and($lekki->state)->toBe('LA')
        ->and($lekki->lga)->toBe('Eti-Osa')
        ->and($lekki->brand_id)->not->toBeNull()
        ->and($lekki->phone_e164)->toBe('+2348034127756')
        ->and($lekki->lat)->toBe('6.430000')
        ->and($lekki->hours['sat'])->toBe([['09:00', '14:00']])
        ->and($lekki->hours['sun'])->toBe([]);
    $ikeja->refresh();
    expect($ikeja->hours['sat'])->toBe([['08:00', '20:00']])
        ->and($ikeja->lga)->toBe('Ikeja');
    expect(PartnerLocation::query()->where('partner_id', $partner->id)->where('state', 'FC')->count())->toBe(2)
        ->and(PartnerLocation::query()->where('partner_id', $partner->id)->count())->toBe(5);

    $entry = AuditEntry::query()->where('action', 'partners.location_import.saved')->sole();
    expect($entry->meta)->toEqual(['partner' => $partner->ulid, 'import' => $import->ulid, 'rows' => 14, 'created' => 3, 'updated' => 1, 'skipped' => 10]);
});

it('previews each outcome and problem row by row', function () {
    $partner = importPartner();
    importExisting($partner);
    $user = $this->partnerUser($partner);
    $import = app(UploadLocationImport::class)->handle($user, $partner, importCsv(importRows()), true);
    $mapping = new LocationMapping(LocationColumnGuesser::guess(importHeader()));
    app(MapLocationImport::class)->handle($user, $import, $mapping);

    $preview = LocationPreview::build($import->refresh());
    $byRow = [];
    foreach ($preview->rows as $row => $result) {
        $byRow[$row] = [$result->outcome, array_map(fn ($p) => $p->value, $result->problems)];
    }

    expect($byRow)->toBe([
        2 => [LocationRowOutcome::New, []],
        3 => [LocationRowOutcome::Update, []],
        4 => [LocationRowOutcome::Duplicate, []],
        5 => [LocationRowOutcome::Duplicate, []],
        6 => [LocationRowOutcome::Problem, ['missing_name']],
        7 => [LocationRowOutcome::Problem, ['missing_address']],
        8 => [LocationRowOutcome::Problem, ['bad_state']],
        9 => [LocationRowOutcome::Problem, ['unknown_brand']],
        10 => [LocationRowOutcome::Problem, ['bad_phone']],
        11 => [LocationRowOutcome::Problem, ['bad_coordinates']],
        12 => [LocationRowOutcome::Problem, ['bad_hours']],
        13 => [LocationRowOutcome::Problem, ['too_long']],
        14 => [LocationRowOutcome::New, []],
        15 => [LocationRowOutcome::New, []],
    ])->and($preview->totals)->toBe(['new' => 3, 'update' => 1, 'duplicate' => 2, 'problem' => 8])
        ->and($preview->total)->toBe(14);
});

it('guesses columns from common header names', function () {
    expect(LocationColumnGuesser::guess(['Shop', 'Address', 'State', 'Local government', 'Brand', 'Phone', 'Latitude', 'Longitude', 'Hours', 'Code']))
        ->toBe(['name' => 0, 'address' => 1, 'state' => 2, 'lga' => 3, 'brand' => 4, 'phone' => 5, 'latitude' => 6, 'longitude' => 7, 'hours' => 8, 'reference' => 9])
        ->and(LocationColumnGuesser::guess(['Location', 'Street', 'state', 'lon', 'lat', 'ID']))
        ->toBe(['name' => 0, 'address' => 1, 'state' => 2, 'lga' => null, 'brand' => null, 'phone' => null, 'latitude' => 4, 'longitude' => 3, 'hours' => null, 'reference' => 5]);
});

it('reads an XLSX file the same way', function () {
    $partner = importPartner();
    $user = $this->partnerUser($partner);
    $path = Xlsx::workbook(sys_get_temp_dir().'/locations-'.uniqid().'.xlsx', [
        Xlsx::row(1, Xlsx::inline('A1', 'Name'), Xlsx::inline('B1', 'Address'), Xlsx::inline('C1', 'State'), Xlsx::inline('D1', 'Hours'))
        .Xlsx::row(2, Xlsx::inline('A2', 'Adebayo Stores Kano'), Xlsx::inline('B2', '1 Bompai Road'), Xlsx::inline('C2', 'Kano'), Xlsx::inline('D2', 'Mon-Sat 8am-8pm'))
        .Xlsx::row(3, Xlsx::inline('A3', 'Adebayo Stores Ibadan'), Xlsx::inline('B3', '2 Ring Road'), Xlsx::inline('C3', 'OY'), Xlsx::inline('D3', '')),
    ]);
    $file = new UploadedFile($path, 'shops.xlsx', null, null, true);

    $import = app(UploadLocationImport::class)->handle($user, $partner, $file, true);
    expect($import->format)->toBe(TableFormat::Xlsx)->and($import->row_count)->toBe(2);

    app(MapLocationImport::class)->handle($user, $import, new LocationMapping(LocationColumnGuesser::guess(['Name', 'Address', 'State', 'Hours'])));
    expect(LocationPreview::build($import->refresh())->totals)->toBe(['new' => 2, 'update' => 0, 'duplicate' => 0, 'problem' => 0]);

    app(SaveLocationImport::class)->handle($user, $import);
    $kano = PartnerLocation::query()->where('partner_id', $partner->id)->where('state', 'KN')->sole();
    expect($kano->hours['sat'])->toBe([['08:00', '20:00']])
        ->and(PartnerLocation::query()->where('partner_id', $partner->id)->where('state', 'OY')->sole()->hours['mon'])->toBe([]);
});

it('saves in one transaction: nothing is written when a row cannot be saved', function () {
    $partner = importPartner();
    importExisting($partner);
    $user = $this->partnerUser($partner);
    $import = app(UploadLocationImport::class)->handle($user, $partner, importCsv(importRows()), true);
    app(MapLocationImport::class)->handle($user, $import, new LocationMapping(LocationColumnGuesser::guess(importHeader())));

    // Room for one more open location only: the 3 new rows do not fit, so nothing is saved.
    app(UpdateSetting::class)->handle('system', 'partners.locations.max', 3);

    expect(importRefusal(fn () => app(SaveLocationImport::class)->handle($user, $import->refresh()), 'locations'))
        ->toBe('Saving these would give you more than 3 open locations. Remove rows or mark locations as closed first.');
    expect(PartnerLocation::query()->where('partner_id', $partner->id)->count())->toBe(2)
        ->and($import->refresh()->status)->toBe(LocationImportStatus::Mapped);
});

it('refuses a file with too many rows, an empty file and a file that is not a table', function () {
    $partner = importPartner();
    $user = $this->partnerUser($partner);
    app(UpdateSetting::class)->handle('system', 'partners.locations.import_max_rows', 100);
    $rows = [importHeader()];
    for ($i = 1; $i <= 101; $i++) {
        $rows[] = ["Shop {$i}", "{$i} Long Street", 'LA', '', '', '', '', '', '', ''];
    }

    expect(importRefusal(fn () => app(UploadLocationImport::class)->handle($user, $partner, importCsv($rows), true)))
        ->toBe('This file has more than 100 rows. Split it into smaller files.')
        ->and(importRefusal(fn () => app(UploadLocationImport::class)->handle($user, $partner, importCsv([importHeader()]), true)))
        ->toBe('The file has no rows.')
        ->and(importRefusal(fn () => app(UploadLocationImport::class)->handle($user, $partner, UploadedFile::fake()->createWithContent('shops.csv', "%PDF-1.4\n\x00\x01"), true)))
        ->toBe('Upload a CSV or XLSX file.');
    expect(LocationImport::query()->count())->toBe(0)
        ->and(Media::query()->count())->toBe(0);

    // The page shows the refusal from the plain post.
    $this->asPartnerUser($partner);
    $this->followingRedirects()->post(importUrl('import', $partner), ['file' => importCsv($rows), 'has_header' => '1'])
        ->assertOk()
        ->assertSee('This file has more than 100 rows. Split it into smaller files.');
});

it('refuses a map that leaves out a needed column or uses a column twice', function () {
    $partner = importPartner();
    $this->asPartnerUser($partner);
    $import = app(UploadLocationImport::class)->handle($this->partnerUser($partner), $partner, importCsv(importRows()), true);

    $this->followingRedirects()->post(importUrl('import.map', $partner, $import), ['columns' => ['name' => '0', 'address' => '0', 'state' => '']])
        ->assertOk()
        ->assertSee('Choose the column with the state')
        ->assertSee('Each column can be used once');
    expect($import->refresh()->status)->toBe(LocationImportStatus::Uploaded);
});

it('cannot save a saved or discarded import again, and cannot save before mapping', function () {
    $partner = importPartner();
    $user = $this->partnerUser($partner);
    $csv = [importHeader(), ['Adebayo Stores Lekki', '5 Admiralty Way, Lekki', 'LA', '', '', '', '', '', '', '']];
    $mapping = new LocationMapping(LocationColumnGuesser::guess(importHeader()));

    $first = app(UploadLocationImport::class)->handle($user, $partner, importCsv($csv), true);
    expect(fn () => app(SaveLocationImport::class)->handle($user, $first))->toThrow(LogicException::class);
    app(MapLocationImport::class)->handle($user, $first, $mapping);
    app(SaveLocationImport::class)->handle($user, $first->refresh());
    expect(fn () => app(SaveLocationImport::class)->handle($user, $first->refresh()))->toThrow(LogicException::class)
        ->and(fn () => app(DiscardLocationImport::class)->handle($user, $first->refresh()))->toThrow(LogicException::class);

    $second = app(UploadLocationImport::class)->handle($user, $partner, importCsv($csv), true);
    app(MapLocationImport::class)->handle($user, $second, $mapping);
    app(DiscardLocationImport::class)->handle($user, $second->refresh());
    expect($second->refresh()->status)->toBe(LocationImportStatus::Discarded)
        ->and(fn () => app(SaveLocationImport::class)->handle($user, $second->refresh()))->toThrow(LogicException::class)
        ->and(PartnerLocation::query()->where('partner_id', $partner->id)->count())->toBe(1);

    // Through the pages: a finished import sends people back to the list.
    $this->asPartnerUser($partner);
    $this->post(importUrl('import.save', $partner, $second))->assertRedirect(LocationResource::getUrl('index'));
    $this->get(LocationResource::getUrl('import-preview', ['import' => $second->ulid]))->assertRedirect(LocationResource::getUrl('index'));
    expect(PartnerLocation::query()->where('partner_id', $partner->id)->count())->toBe(1);
});

it('keeps the file for 24 hours, and lets it go when saved or discarded', function () {
    $partner = importPartner();
    $user = $this->partnerUser($partner);
    $this->travelTo(CarbonImmutable::parse('2027-01-07 10:00:00'));
    $import = app(UploadLocationImport::class)->handle($user, $partner, importCsv([importHeader(), ['Adebayo Stores Lekki', '5 Admiralty Way, Lekki', 'LA', '', '', '', '', '', '', '']]), true);
    $media = $import->media;
    expect($media->expires_at?->toDateTimeString())->toBe('2027-01-08 10:00:00')
        ->and($media->visibility)->toBe('private');
    Storage::disk('local')->assertExists($media->path);

    app(DiscardLocationImport::class)->handle($user, $import);
    expect($media->refresh()->expires_at?->toDateTimeString())->toBe('2027-01-07 10:00:00');

    $this->travelTo(CarbonImmutable::parse('2027-01-07 10:05:00'));
    app(PurgeExpiredMedia::class)->handle();
    Storage::disk('local')->assertMissing($media->path);
});

it('refuses a Cashier, and people with no access to the partner', function () {
    $partner = importPartner();
    $import = app(UploadLocationImport::class)->handle($this->partnerUser($partner), $partner, importCsv(importRows()), true);

    $this->asPartnerUser($partner, PartnerRoles::CASHIER);
    $this->get(LocationResource::getUrl('import'))->assertForbidden();
    $this->get(LocationResource::getUrl('import-map', ['import' => $import->ulid]))->assertForbidden();
    $this->get(LocationResource::getUrl('import-preview', ['import' => $import->ulid]))->assertForbidden();
    $this->post(importUrl('import', $partner), ['file' => importCsv(importRows()), 'has_header' => '1'])->assertForbidden();
    $this->post(importUrl('import.map', $partner, $import), ['columns' => ['name' => '0', 'address' => '1', 'state' => '2']])->assertForbidden();
    $this->post(importUrl('import.save', $partner, $import))->assertForbidden();
    $this->post(importUrl('import.discard', $partner, $import))->assertForbidden();

    $cashier = auth()->user();
    expect(fn () => app(UploadLocationImport::class)->handle($cashier, $partner, importCsv(importRows()), true))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    expect(LocationImport::query()->count())->toBe(1);
});

it("answers 404 for another partner's import", function () {
    $partner = importPartner();
    $other = test()->partner(['trading_name' => 'Other Pharmacy']);
    $theirs = app(UploadLocationImport::class)->handle($this->partnerUser($other), $other, importCsv(importRows()), true);

    $this->asPartnerUser($partner);
    $this->get(LocationResource::getUrl('import-map', ['import' => $theirs->ulid]))->assertNotFound();
    $this->get(LocationResource::getUrl('import-preview', ['import' => $theirs->ulid]))->assertNotFound();
    $this->post(importUrl('import.map', $partner, $theirs), ['columns' => ['name' => '0', 'address' => '1', 'state' => '2']])->assertNotFound();
    $this->post(importUrl('import.save', $partner, $theirs))->assertNotFound();
    $this->post(importUrl('import.discard', $partner, $theirs))->assertNotFound();
    expect($theirs->refresh()->status)->toBe(LocationImportStatus::Uploaded);
});

it('keeps imports inside their partner', function () {
    $this->assertCannotSeeAcrossPartners(LocationImport::class, function (Partner $partner): LocationImport {
        $import = new LocationImport;
        $import->forceFill(['partner_id' => $partner->id, 'format' => TableFormat::Csv, 'status' => LocationImportStatus::Uploaded])->save();

        return $import;
    });
});

it('refuses staff discarding an import of a partner that is not an assisted draft', function () {
    $partner = importPartner('live');
    $import = app(UploadLocationImport::class)->handle($this->partnerUser($partner), $partner, importCsv(importRows()), true);
    $staff = $this->staff(['partners.partners.view', 'partners.partners.manage']);

    expect(fn () => app(DiscardLocationImport::class)->handle($staff, $import))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});
