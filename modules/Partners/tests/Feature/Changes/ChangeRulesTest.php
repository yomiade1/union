<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Partners\Actions\OpenChangeRequest;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SaveLocation;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\WithdrawChangeRequest;
use Modules\Partners\Data\LocationData;
use Modules\Partners\Enums\ChangeRequestStatus;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Panels\Partner\Pages\Task;
use Modules\Partners\Scopes\PartnerScope;

beforeEach(function () {
    Notification::fake();
});

function changeLocation(array $overrides = []): LocationData
{
    return new LocationData(...$overrides + [
        'name' => 'Ade Pharmacy Yaba',
        'address' => '4 Herbert Macaulay Way, Yaba',
        'state' => 'LA',
        'hours' => ['mon' => [['08:00', '20:00']]],
    ]);
}

it('opens a request for a live partner\'s legal name and leaves the value as it was', function () {
    $partner = $this->livePartner(['legal_name' => 'Ade Pharmacy Limited']);
    $owner = $this->asPartnerUser($partner);

    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::LegalName, 'Ade Pharmacy and Stores Limited');

    $request = ChangeRequest::pendingFor($partner);
    expect($partner->refresh()->legal_name)->toBe('Ade Pharmacy Limited')
        ->and($request)->not->toBeNull()
        ->and($request->fields)->toBe(['legal_name' => ['before' => 'Ade Pharmacy Limited', 'after' => 'Ade Pharmacy and Stores Limited']])
        ->and($request->requested_by)->toBe($owner->id)
        ->and(DB::table('change_requests')->value('fields'))->not->toContain('Stores');
});

it('saves a live partner\'s website and same-state location at once', function () {
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);

    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::Website, 'https://adepharmacy.ng');
    $location = app(SaveLocation::class)->handle($owner, $partner, null, changeLocation());
    $existing = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)->orderBy('id')->first();
    app(SaveLocation::class)->handle($owner, $partner, $existing, changeLocation([
        'name' => $existing->name, 'address' => $existing->address, 'hours' => ['tue' => [['09:00', '17:00']]],
    ]));

    expect($partner->refresh()->website)->toBe('https://adepharmacy.ng')
        ->and($location->status)->toBe(LocationStatus::Active)
        ->and($existing->refresh()->status)->toBe(LocationStatus::Active)
        ->and($existing->hours['tue'])->toBe([['09:00', '17:00']])
        ->and(ChangeRequest::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('saves the legal name at once before going live', function () {
    $partner = $this->partner(['legal_name' => 'Ade Pharmacy Limited']);
    $owner = $this->asPartnerUser($partner);

    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::LegalName, 'Ade Pharmacy and Stores Limited');

    expect($partner->refresh()->legal_name)->toBe('Ade Pharmacy and Stores Limited')
        ->and(ChangeRequest::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('follows the review fields setting', function () {
    app(UpdateSetting::class)->handle('system', 'partners.changes.review_fields', ['owner_name']);
    $partner = $this->livePartner(['legal_name' => 'Ade Pharmacy Limited', 'owner_name' => 'Ade Okafor']);
    $owner = $this->asPartnerUser($partner);

    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::LegalName, 'Ade Stores Limited');
    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::OwnerName, 'Adebayo Okafor');

    expect($partner->refresh()->legal_name)->toBe('Ade Stores Limited')
        ->and($partner->owner_name)->toBe('Ade Okafor')
        ->and(array_keys(ChangeRequest::pendingFor($partner)->fields))->toBe(['owner_name']);
});

it('keeps one pending request per subject: a new change replaces the pending value', function () {
    app(UpdateSetting::class)->handle('system', 'partners.changes.review_fields', ['legal_name', 'trading_name']);
    $partner = $this->livePartner(['legal_name' => 'Ade Pharmacy Limited', 'trading_name' => 'Ade Pharmacy']);
    $owner = $this->asPartnerUser($partner);
    $save = app(SaveBusinessField::class);

    $save->handle($owner, $partner, PartnerField::LegalName, 'Ade Stores Limited');
    $save->handle($owner, $partner, PartnerField::LegalName, 'Ade Stores and Pharmacy Limited');
    $save->handle($owner, $partner, PartnerField::TradingName, 'Ade Stores');

    $requests = ChangeRequest::query()->withoutGlobalScopes()->get();
    expect($requests)->toHaveCount(1)
        ->and($requests->first()->fields)->toBe([
            'legal_name' => ['before' => 'Ade Pharmacy Limited', 'after' => 'Ade Stores and Pharmacy Limited'],
            'trading_name' => ['before' => 'Ade Pharmacy', 'after' => 'Ade Stores'],
        ]);

    // Changing a field back drops it; nothing left withdraws the request.
    $save->handle($owner, $partner, PartnerField::LegalName, 'Ade Pharmacy Limited');
    $save->handle($owner, $partner, PartnerField::TradingName, 'Ade Pharmacy');
    expect($requests->first()->refresh()->status)->toBe(ChangeRequestStatus::Withdrawn)
        ->and(ChangeRequest::pendingFor($partner))->toBeNull();
});

it('checks a requested value as a direct save would', function () {
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);

    expect(fn () => app(OpenChangeRequest::class)->handle($owner, $partner, ['cac' => 'XX12']))->toThrow(ValidationException::class)
        ->and(fn () => app(OpenChangeRequest::class)->handle($owner, $partner, ['type' => 'casino']))->toThrow(ValidationException::class)
        ->and(fn () => app(OpenChangeRequest::class)->handle($owner, $partner, ['legal_name' => 'A']))->toThrow(ValidationException::class)
        ->and(ChangeRequest::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('shows the change on the task page and lets the partner withdraw it', function () {
    $this->handleEveryTask();
    $partner = $this->livePartner(['legal_name' => 'Ade Pharmacy Limited']);
    app(SyncPartnerRequirements::class)->handle($partner);
    $owner = $this->asPartnerUser($partner);
    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::LegalName, 'Ade Stores Limited');

    Livewire::test(Task::class, ['key' => 'business_details'])
        ->assertSee(__('partners.changes.sent_heading'))
        ->assertSee('Sent for review: Ade Stores Limited')
        ->call('withdrawChange')
        ->assertDontSee(__('partners.changes.sent_heading'));

    expect(ChangeRequest::query()->withoutGlobalScopes()->sole()->status)->toBe(ChangeRequestStatus::Withdrawn)
        ->and(fn () => app(WithdrawChangeRequest::class)->handle($owner, ChangeRequest::query()->withoutGlobalScopes()->sole()))->toThrow(LogicException::class);
});
