<?php

declare(strict_types=1);

use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Locations\HoursText;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Support\PartnerRoles;

function exportPartner(): Partner
{
    $partner = test()->partner(['trading_name' => 'Adebayo Stores']);
    $brand = PartnerBrand::query()->where('partner_id', $partner->id)->sole();

    PartnerLocation::factory()->create([
        'partner_id' => $partner->id, 'brand_id' => $brand->id, 'name' => 'Adebayo Stores Ikeja', 'address' => '12 Allen Avenue, Ikeja',
        'state' => 'LA', 'lga' => 'Ikeja', 'phone_e164' => '+2348034127756', 'lat' => '6.601838', 'lng' => '3.351486',
        'hours' => HoursText::parse('Mon-Fri 08:00-18:00; Sat 09:00-14:00; Sun closed'), 'external_ref' => 'IKJ-01',
    ]);
    PartnerLocation::factory()->create([
        'partner_id' => $partner->id, 'name' => '=HYPERLINK("http://example.test")', 'address' => '@SUM(1+1), Wuse',
        'state' => 'FC', 'hours' => [], 'external_ref' => '-5', 'status' => LocationStatus::Closed,
    ]);

    return $partner;
}

/**
 * @return list<list<string>>
 */
function exportRows(string $csv): array
{
    expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF");
    $rows = [];
    foreach (preg_split('/\r?\n/', trim(substr($csv, 3))) as $line) {
        $rows[] = str_getcsv($line, ',', '"', '');
    }

    return $rows;
}

it('downloads the locations as a CSV file with a header row', function () {
    $partner = exportPartner();
    $this->asPartnerUser($partner);

    $response = $this->get(route('filament.partner.partners.locations.export', ['tenant' => $partner->ulid]))->assertOk();
    $rows = exportRows($response->streamedContent());

    expect($rows[0])->toBe(['Name', 'Address', 'State', 'LGA', 'Brand', 'Phone', 'Latitude', 'Longitude', 'Hours', 'Reference', 'Status'])
        ->and($rows[1])->toBe(['Adebayo Stores Ikeja', '12 Allen Avenue, Ikeja', 'Lagos', 'Ikeja', 'Adebayo Stores', '0803 412 7756', '6.601838', '3.351486',
            'Mon-Fri 08:00-18:00; Sat 09:00-14:00; Sun closed', 'IKJ-01', 'Open'])
        ->and(count($rows))->toBe(3);
});

it('puts an apostrophe before cells that a spreadsheet would run as a formula', function () {
    $partner = exportPartner();
    $this->asPartnerUser($partner);

    $rows = exportRows($this->get(route('filament.partner.partners.locations.export', ['tenant' => $partner->ulid]))->streamedContent());

    expect($rows[2][0])->toBe('\'=HYPERLINK("http://example.test")')
        ->and($rows[2][1])->toBe("'@SUM(1+1), Wuse")
        ->and($rows[2][2])->toBe('Federal Capital Territory')
        ->and($rows[2][8])->toBe('Mon-Sun closed')
        ->and($rows[2][9])->toBe("'-5")
        ->and($rows[2][10])->toBe('Closed');
});

it('sends an attachment that is never stored, and audits the count', function () {
    $partner = exportPartner();
    $this->asPartnerUser($partner);

    $response = $this->get(route('filament.partner.partners.locations.export', ['tenant' => $partner->ulid]))->assertOk();
    $response->streamedContent();

    expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename=locations.csv')
        ->and($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    $entry = AuditEntry::query()->where('action', 'partners.locations.exported')->sole();
    expect($entry->meta)->toEqual(['partner' => $partner->ulid, 'count' => 2]);
});

it('refuses a Cashier', function () {
    $partner = exportPartner();
    $this->asPartnerUser($partner, PartnerRoles::CASHIER);

    $this->get(route('filament.partner.partners.locations.export', ['tenant' => $partner->ulid]))->assertForbidden();
    expect(AuditEntry::query()->where('action', 'partners.locations.exported')->exists())->toBeFalse();
});
