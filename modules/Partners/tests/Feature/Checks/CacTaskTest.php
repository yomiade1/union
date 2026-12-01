<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\ConfirmCacLookup;
use Modules\Partners\Actions\LookUpCac;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Checks\CheckResult;
use Modules\Partners\Data\CacCorrection;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;
use Modules\Partners\Support\PartnerRoles;

function cacPartner(array $attributes = []): Partner
{
    $partner = test()->partner(['trading_name' => 'Adebayo Stores', ...$attributes]);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function cacRow(Partner $partner, string $key = 'cac'): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole();
}

function cacFound(array $data = []): CheckResult
{
    return CheckResult::found([
        'legal_name' => 'ADEBAYO STORES LIMITED',
        'registered_on' => '2019-03-14',
        'address' => '12 Allen Avenue, Ikeja, Lagos',
        'company_status' => 'ACTIVE',
        'directors' => [['name' => 'BOLA ADEBAYO', 'role' => 'director'], ['name' => 'KEMI OKAFOR', 'role' => 'director']],
        ...$data,
    ], 'ref-1');
}

function flagNames(Partner $partner): array
{
    return array_column($partner->refresh()->flags, 'flag');
}

beforeEach(function () {
    $this->checks = $this->fakeChecks();
});

it('fills the legal name, registration date, address and owner from a valid RC number', function () {
    $partner = cacPartner();
    $this->asPartnerUser($partner);
    $this->checks->respond(CheckType::Cac, 'RC1234567', cacFound());

    Livewire::test(Task::class, ['key' => 'cac'])
        ->set('cacType', 'rc')
        ->set('cacNumber', 'rc 1234567')
        ->call('lookUp')
        ->assertHasNoErrors()
        ->assertSee('ADEBAYO STORES LIMITED')
        ->assertSee('14 Mar 2019')
        ->assertSee('12 Allen Avenue, Ikeja, Lagos')
        ->assertSee('BOLA ADEBAYO')
        ->assertSee('This is right')
        ->assertSee('Something is wrong')
        ->call('confirmLookup')
        ->assertHasNoErrors();

    $partner->refresh();
    expect($partner->cac_no)->toBe('RC1234567')
        ->and($partner->cac_type)->toBe(CacType::Rc)
        ->and($partner->legal_name)->toBe('ADEBAYO STORES LIMITED')
        ->and($partner->cac_registered_on?->toDateString())->toBe('2019-03-14')
        ->and($partner->registered_address)->toBe('12 Allen Avenue, Ikeja, Lagos')
        ->and($partner->owner_name)->toBe('Bola Adebayo')
        ->and($partner->owner_role)->toBe('director')
        ->and(cacRow($partner)->check_id)->toBe(PartnerCheck::query()->sole()->id)
        ->and(cacRow($partner, 'owner')->status)->toBe(RequirementStatus::Submitted);
});

it('keeps an owner already given', function () {
    $partner = cacPartner(['owner_name' => 'Tunde Bello', 'owner_role' => 'owner']);
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'cac'])
        ->set('cacNumber', '1234567')->call('lookUp')->call('confirmLookup');

    expect($partner->refresh()->owner_name)->toBe('Tunde Bello')
        ->and($partner->owner_role)->toBe('owner');
});

it('normalises BN and IT numbers and sends the type to the check', function (string $type, string $typed, string $saved) {
    $partner = cacPartner();
    $user = $this->partnerUser($partner);

    app(LookUpCac::class)->handle($user, $partner, CacType::from($type), $typed);

    expect($partner->refresh()->cac_no)->toBe($saved)
        ->and($partner->cac_type)->toBe(CacType::from($type))
        ->and($this->checks->calls()[0]['input']->number)->toBe($saved)
        ->and($this->checks->calls()[0]['input']->cacType)->toBe(CacType::from($type));
})->with([
    'business name' => ['bn', 'bn 2345678', 'BN2345678'],
    'trustees' => ['it', '34567', 'IT34567'],
]);

it('refuses a number of the wrong shape', function (string $typed) {
    $partner = cacPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'cac'])
        ->set('cacType', 'rc')->set('cacNumber', $typed)->call('lookUp')
        ->assertHasErrors(['cacNumber'])
        ->assertSee('Enter a registration number like RC 1234567');

    expect($this->checks->calls())->toBe([])
        ->and($partner->refresh()->cac_no)->toBeNull();
})->with(['', 'BN1234567', 'RC12345678901', 'RC12A45']);

it('passes on confirm when the requirement auto-passes, and is sent without', function (bool $autoPass, RequirementStatus $status) {
    $this->requirementSet([['key' => 'cac_auto', 'type' => 'check', 'group' => 'proof', 'auto_pass' => $autoPass,
        'rules' => ['check' => 'cac', 'fallback_formats' => ['pdf'], 'fallback_max_mb' => 5]]]);
    $partner = cacPartner(['type' => 'regulated']);
    $user = $this->partnerUser($partner);

    $check = app(LookUpCac::class)->handle($user, $partner, CacType::Rc, '1234567');
    app(ConfirmCacLookup::class)->handle($user, cacRow($partner, 'cac_auto'), $check, null);

    expect(cacRow($partner, 'cac_auto')->status)->toBe($status);
})->with([
    'auto pass' => [true, RequirementStatus::Passed],
    'no auto pass' => [false, RequirementStatus::Submitted],
]);

it('saves corrected values, flags cac_corrected and leaves the task sent', function () {
    $partner = cacPartner();
    $this->asPartnerUser($partner);
    $this->checks->respond(CheckType::Cac, 'RC1234567', cacFound());

    Livewire::test(Task::class, ['key' => 'cac'])
        ->set('cacNumber', '1234567')->call('lookUp')
        ->call('startCorrection')
        ->assertSet('correctLegalName', 'ADEBAYO STORES LIMITED')
        ->assertSet('correctAddress', '12 Allen Avenue, Ikeja, Lagos')
        ->assertSet('correctRegisteredOn', '2019-03-14')
        ->set('correctLegalName', 'Adebayo Stores Nigeria Limited')
        ->set('correctAddress', '14 Allen Avenue, Ikeja, Lagos')
        ->set('correctRegisteredOn', '2019-03-15')
        ->call('confirmCorrection')
        ->assertHasNoErrors();

    $partner->refresh();
    $check = PartnerCheck::query()->sole();
    expect($partner->legal_name)->toBe('Adebayo Stores Nigeria Limited')
        ->and($partner->registered_address)->toBe('14 Allen Avenue, Ikeja, Lagos')
        ->and($partner->cac_registered_on?->toDateString())->toBe('2019-03-15')
        ->and(cacRow($partner)->status)->toBe(RequirementStatus::Submitted)
        ->and(flagNames($partner))->toContain('cac_corrected');
    $flag = collect($partner->flags)->firstWhere('flag', 'cac_corrected');
    expect($flag['detail'])->toBe(['check' => $check->ulid]);

    $audit = AuditEntry::query()->where('action', 'partners.cac.confirmed')->sole();
    expect($audit->meta)->toEqual(['partner' => $partner->ulid, 'check' => $check->ulid, 'corrected' => true]);
    expect(json_encode($audit->toArray()))->not->toContain('1234567')->not->toContain('BOLA');
});

it('refuses a correction with an empty name or a future date', function () {
    $partner = cacPartner();
    $user = $this->partnerUser($partner);
    $check = app(LookUpCac::class)->handle($user, $partner, CacType::Rc, '1234567');

    expect(fn () => app(ConfirmCacLookup::class)->handle($user, cacRow($partner), $check, new CacCorrection('A', '12 Allen Avenue', now()->toImmutable()->addDay())))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect($partner->refresh()->legal_name)->toBeNull();
});

it('flags new_business for a registration younger than the setting', function () {
    app(UpdateSetting::class)->handle('system', 'partners.flags.new_business_months', 6);
    $partner = cacPartner();
    $user = $this->partnerUser($partner);
    $this->checks->respond(CheckType::Cac, 'RC1234567', cacFound(['registered_on' => now()->subMonths(3)->toDateString()]));

    $check = app(LookUpCac::class)->handle($user, $partner, CacType::Rc, '1234567');
    app(ConfirmCacLookup::class)->handle($user, cacRow($partner), $check, null);

    expect(flagNames($partner))->toContain('new_business')->not->toContain('cac_corrected');
});

it('does not flag an older registration as new', function () {
    $partner = cacPartner();
    $user = $this->partnerUser($partner);

    $check = app(LookUpCac::class)->handle($user, $partner, CacType::Rc, '1234567');
    app(ConfirmCacLookup::class)->handle($user, cacRow($partner), $check, null);

    expect(flagNames($partner))->toBe([]);
});

it('flags duplicate_cac when another partner has the same number', function () {
    $other = $this->partner(['cac_no' => 'RC1234567', 'cac_type' => 'rc']);
    $offboarded = $this->partner(['cac_no' => 'RC1234567', 'cac_type' => 'rc'], 'offboarded');
    $partner = cacPartner();
    $user = $this->partnerUser($partner);

    $check = app(LookUpCac::class)->handle($user, $partner, CacType::Rc, '1234567');
    app(ConfirmCacLookup::class)->handle($user, cacRow($partner), $check, null);

    $flag = collect($partner->refresh()->flags)->firstWhere('flag', 'duplicate_cac');
    expect($flag['detail'])->toBe(['partners' => [$other->ulid]])
        ->and($flag['detail']['partners'])->not->toContain($offboarded->ulid);
});

it('shows the retry and the upload choice when the number is not found', function () {
    $partner = cacPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'cac'])
        ->set('cacNumber', '1234000')->call('lookUp')
        ->assertHasNoErrors()
        ->assertSee('We could not find RC1234000. Check the number and try again, or upload your certificate.')
        ->assertSee('Look up')
        ->assertSee('Upload your certificate instead')
        ->assertDontSee('This is right');

    $row = cacRow($partner);
    expect($row->fallback)->toBeFalse()
        ->and($row->status)->toBe(RequirementStatus::Missing)
        ->and($row->note)->toBe('We could not find RC1234000. Check the number and try again, or upload your certificate.');
});

it('switches to an upload when the service is down, and the upload works (no dead end)', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    $partner = cacPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'cac'])
        ->set('cacNumber', '1234999')->call('lookUp')
        ->assertHasNoErrors();

    $row = cacRow($partner);
    expect($row->fallback)->toBeTrue()
        ->and($row->note)->toBe("We could not check this automatically. Upload your certificate and we'll check it by hand.");

    $this->get('/partner/'.$partner->ulid.'/tasks/cac')->assertOk()
        ->assertSee("We could not check this automatically. Upload your certificate and we'll check it by hand.")
        ->assertSee('PDF, JPG or PNG, up to 5 MB.')
        ->assertSee('enctype="multipart/form-data"', false);

    $this->post('/partner/'.$partner->ulid.'/tasks/cac/document', ['file' => $this->documentUpload('pdf')])
        ->assertRedirect(url('/partner/'.$partner->ulid.'/tasks/cac'));

    expect(cacRow($partner)->status)->toBe(RequirementStatus::Submitted)
        ->and(cacRow($partner)->media_id)->not->toBeNull();
});

it('shows the CAC page, with directors, to owners only and 403 to a Cashier', function () {
    $partner = cacPartner();
    $user = $this->asPartnerUser($partner, PartnerRoles::CASHIER);

    $this->get('/partner/'.$partner->ulid.'/tasks/cac')->assertForbidden();
    expect(fn () => app(LookUpCac::class)->handle($user, $partner, CacType::Rc, '1234567'))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});

it('opens the CAC task from the checklist and shows the lookup form', function () {
    $partner = cacPartner();
    $this->asPartnerUser($partner);

    $this->get('/partner/'.$partner->ulid)->assertOk()
        ->assertSee('href="'.url('/partner/'.$partner->ulid.'/tasks/cac').'"', false);
    $this->get('/partner/'.$partner->ulid.'/tasks/cac')->assertOk()
        ->assertSee('CAC registration')
        ->assertSee('Type of registration')
        ->assertSee('Company (RC)')
        ->assertSee('Business name (BN)')
        ->assertSee('Incorporated trustees (IT)')
        ->assertSee('Registration number')
        ->assertSee('As on your CAC certificate, for example RC 1234567.')
        ->assertSee('Look up');
});

it('blocks Send for review while the CAC task is undone, with the real task pages', function () {
    $partner = cacPartner();
    $user = $this->partnerUser($partner);
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', '!=', 'cac')
        ->update(['status' => RequirementStatus::Passed->value]);

    expect(fn () => app(Modules\Partners\Actions\SubmitPartnerForReview::class)->handle($user, $partner))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    $check = app(LookUpCac::class)->handle($user, $partner, CacType::Rc, '1234567');
    app(ConfirmCacLookup::class)->handle($user, cacRow($partner), $check, null);
    app(Modules\Partners\Actions\SubmitPartnerForReview::class)->handle($user, $partner->refresh());

    expect($partner->refresh()->status->value)->toBe('submitted');
});

it('checks a NIN where a set asks for one, without keeping the number', function () {
    $this->requirementSet([['key' => 'director_nin', 'type' => 'check', 'group' => 'business', 'auto_pass' => true,
        'label' => ['en' => 'Director NIN'], 'rules' => ['check' => 'nin', 'fallback_formats' => ['pdf'], 'fallback_max_mb' => 5]]]);
    $partner = cacPartner(['type' => 'regulated', 'legal_name' => 'Adebayo Stores Limited']);
    $this->asPartnerUser($partner);
    $this->checks->respond(CheckType::Nin, '70123456789', CheckResult::found(['full_name' => 'ADEBAYO STORES']));

    Livewire::test(Task::class, ['key' => 'director_nin'])
        ->assertSee('National identity number (NIN)')
        ->set('nin', '7012345678')->call('checkNin')->assertHasErrors(['nin'])
        ->set('nin', '70123456789')->call('checkNin')->assertHasNoErrors()
        ->assertSet('nin', '');

    $check = PartnerCheck::query()->sole();
    expect(cacRow($partner, 'director_nin')->status)->toBe(RequirementStatus::Passed)
        ->and($check->result)->toBe(['found' => true])
        ->and(json_encode(Illuminate\Support\Facades\DB::table('partner_checks')->first()))->not->toContain('70123456789');
});
