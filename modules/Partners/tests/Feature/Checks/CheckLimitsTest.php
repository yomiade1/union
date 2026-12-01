<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\CheckIdentityNumber;
use Modules\Partners\Actions\ResetCheckTask;
use Modules\Partners\Actions\RunCheck;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckResult;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\ViewPartner;

/**
 * Checks cannot be used as lookups on other people's numbers (M4 close review).
 */
beforeEach(function () {
    $this->checks = $this->fakeChecks();
});

function ninPartner(): Partner
{
    test()->requirementSet([['key' => 'director_nin', 'type' => 'check', 'group' => 'business', 'auto_pass' => true,
        'label' => ['en' => 'Director NIN'], 'rules' => ['check' => 'nin', 'fallback_formats' => ['pdf'], 'fallback_max_mb' => 5]]]);
    $partner = test()->partner(['type' => 'regulated', 'trading_name' => 'Adebayo Stores', 'legal_name' => 'Adebayo Stores Limited', 'owner_name' => 'Adebayo Okafor']);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function ninRow(Partner $partner): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'director_nin')->sole();
}

it('allows one NIN check per task and locks the owner name until staff reset it', function () {
    $partner = ninPartner();
    $owner = $this->partnerUser($partner);
    $this->checks->respond(CheckType::Nin, '70123456789', CheckResult::notFound());

    app(CheckIdentityNumber::class)->handle($owner, ninRow($partner), '70123456789');

    expect(fn () => app(CheckIdentityNumber::class)->handle($owner, ninRow($partner), '70123456780'))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::OwnerName, 'Someone Else'))
        ->toThrow(ValidationException::class)
        ->and($this->checks->calls())->toHaveCount(1)
        ->and($partner->refresh()->owner_name)->toBe('Adebayo Okafor');

    expect(fn () => app(ResetCheckTask::class)->handle($owner, ninRow($partner)))->toThrow(AuthorizationException::class);

    $staff = $this->staff(['partners.partners.view', 'partners.partners.manage']);
    app(ResetCheckTask::class)->handle($staff, ninRow($partner));
    expect(ninRow($partner)->check_id)->toBeNull()
        ->and(ninRow($partner)->status)->toBe(RequirementStatus::Missing)
        ->and(AuditEntry::query()->where('action', 'partners.requirement.reset')->count())->toBe(1);

    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::OwnerName, 'Adebayo Okafor-Bello');
    app(CheckIdentityNumber::class)->handle($owner, ninRow($partner), '70123456780');
    expect($this->checks->calls())->toHaveCount(2);
});

it('does not count a NIN check the provider could not answer', function () {
    $partner = ninPartner();
    $owner = $this->partnerUser($partner);
    $this->checks->respond(CheckType::Nin, '70123456789', CheckResult::unavailable('timeout'));

    app(CheckIdentityNumber::class)->handle($owner, ninRow($partner), '70123456789');
    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::OwnerName, 'Adebayo Okafor-Bello');

    expect($partner->refresh()->owner_name)->toBe('Adebayo Okafor-Bello');
});

it('offers staff a reset on a checked NIN task', function () {
    $partner = ninPartner();
    $this->checks->respond(CheckType::Nin, '70123456789', CheckResult::found(['full_name' => 'ADEBAYO OKAFOR']));
    app(CheckIdentityNumber::class)->handle($this->partnerUser($partner), ninRow($partner), '70123456789');
    $this->asStaff(['partners.partners.view', 'partners.partners.manage']);

    Livewire::test(ViewPartner::class, ['record' => $partner->ulid])
        ->assertSee('Allow another check')
        ->callAction(Filament\Actions\Testing\TestAction::make('resetCheck')->arguments(['key' => 'director_nin']));

    expect(ninRow($partner)->check_id)->toBeNull();
});

it('caps checks per person per day across partners', function () {
    app(UpdateSetting::class)->handle('system', 'partners.checks.per_user_per_day', 2);
    $first = $this->partner();
    $second = $this->partner();
    $owner = $this->partnerUser($first);
    (new Modules\Partners\Models\PartnerUser)->forceFill([
        'partner_id' => $second->id, 'user_id' => $owner->id,
        'role_id' => Spatie\Permission\Models\Role::query()->where('name', 'Partner owner')->value('id'), 'status' => 'active', 'all_locations' => true,
    ])->save();
    Modules\Partners\Support\PartnerAccess::forget($owner);

    app(RunCheck::class)->handle($owner, $first, CheckType::Tin, new CheckInput('11111111-0001'));
    app(RunCheck::class)->handle($owner, $second, CheckType::Tin, new CheckInput('11111111-0002'));
    $capped = app(RunCheck::class)->handle($owner, $second, CheckType::Tin, new CheckInput('11111111-0003'));

    expect($capped->status)->toBe(CheckStatus::Unavailable)->and($capped->error)->toBe('cap')
        ->and($this->checks->calls())->toHaveCount(2)
        ->and(app(RunCheck::class)->handle('system', $second, CheckType::Tin, new CheckInput('11111111-0004'))->status)->toBe(CheckStatus::Found);
});

it('flags the partner after partners.checks.not_found_flag_after not-found answers', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);
    foreach (['11111111-0001', '11111111-0002', '11111111-0003'] as $i => $number) {
        $this->checks->respond(CheckType::Tin, $number, CheckResult::notFound());
        app(RunCheck::class)->handle($owner, $partner, CheckType::Tin, new CheckInput($number));
        expect($partner->refresh()->hasFlag(PartnerFlag::ChecksNotFound))->toBe($i === 2);
    }
});
