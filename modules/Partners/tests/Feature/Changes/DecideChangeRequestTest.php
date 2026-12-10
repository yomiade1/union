<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\DecideChangeRequest;
use Modules\Partners\Actions\OpenChangeRequest;
use Modules\Partners\Actions\SaveLocation;
use Modules\Partners\Data\LocationData;
use Modules\Partners\Enums\ChangeRequestStatus;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Notifications\ChangeRequestDecided;
use Modules\Partners\Panels\Admin\Resources\ChangeRequestResource\Pages\ListChangeRequests;
use Modules\Partners\Panels\Admin\Resources\ChangeRequestResource\Pages\ViewChangeRequest;
use Modules\Partners\Scopes\PartnerScope;

const CHANGE_STAFF = ['core.admin.access', 'partners.partners.view', 'partners.changes.review'];

beforeEach(function () {
    Notification::fake();
});

it('approves a CAC and name change, applies it and runs the checks and flags again', function () {
    app(UpdateSetting::class)->handle('system', 'partners.changes.review_fields', ['legal_name', 'cac', 'type']);
    $other = $this->livePartner(['cac_no' => 'RC765432', 'cac_type' => 'rc']);
    $partner = $this->livePartner(['legal_name' => 'Ade Pharmacy Limited', 'cac_no' => 'RC123456', 'cac_type' => 'rc']);
    $owner = $this->partnerUser($partner);
    $request = app(OpenChangeRequest::class)->handle($owner, $partner, ['cac' => 'rc 765432', 'legal_name' => 'Ade Casino Limited', 'type' => 'chain']);
    $staff = $this->asStaff(CHANGE_STAFF);

    app(DecideChangeRequest::class)->handle($staff, $request, true);

    $partner->refresh();
    $flags = array_column($partner->flags, 'flag');
    expect($partner->cac_no)->toBe('RC765432')
        ->and($partner->legal_name)->toBe('Ade Casino Limited')
        ->and($partner->type->slug)->toBe('chain')
        ->and($flags)->toContain(PartnerFlag::DuplicateCac->value)
        ->and($flags)->toContain(PartnerFlag::RestrictedWords->value)
        ->and($request->refresh()->status)->toBe(ChangeRequestStatus::Approved)
        ->and($request->reviewer_id)->toBe($staff->id);
    Notification::assertSentTo($owner, ChangeRequestDecided::class, fn (ChangeRequestDecided $n): bool => $n->approved
        && $n->items === ['CAC number', 'Legal name', 'Business type']);
    expect($other->refresh()->cac_no)->toBe('RC765432');
});

it('needs a note to decline, and keeps the value', function () {
    $partner = $this->livePartner(['legal_name' => 'Ade Pharmacy Limited']);
    $owner = $this->partnerUser($partner);
    $request = app(OpenChangeRequest::class)->handle($owner, $partner, ['legal_name' => 'Ade Stores Limited']);
    $staff = $this->asStaff(CHANGE_STAFF);

    expect(fn () => app(DecideChangeRequest::class)->handle($staff, $request, false, 'no'))->toThrow(ValidationException::class);

    app(DecideChangeRequest::class)->handle($staff, $request, false, 'Send the CAC certificate that shows the new name.');

    expect($partner->refresh()->legal_name)->toBe('Ade Pharmacy Limited')
        ->and($request->refresh()->status)->toBe(ChangeRequestStatus::Declined)
        ->and($request->note)->toBe('Send the CAC certificate that shows the new name.')
        ->and(fn () => app(DecideChangeRequest::class)->handle($staff, $request, true))->toThrow(ValidationException::class);
    Notification::assertSentTo($owner, ChangeRequestDecided::class, fn (ChangeRequestDecided $n): bool => ! $n->approved);
});

it('keeps a location in a new state pending until staff approve it', function () {
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);

    $location = app(SaveLocation::class)->handle($owner, $partner, null, new LocationData(
        name: 'Ade Pharmacy Kano', address: '3 Bompai Road, Kano', state: 'KN', hours: ['mon' => [['08:00', '20:00']]],
    ));

    $request = ChangeRequest::pendingFor($location);
    expect($location->status)->toBe(LocationStatus::Pending)
        ->and($request)->not->toBeNull()
        ->and(DecideChangeRequest::labels($request))->toBe(['New location in Kano'])
        // Members only ever see open locations (checked again in S5.19).
        ->and(PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->where('status', LocationStatus::Active->value)->pluck('state')->all())->toBe(['LA']);

    app(DecideChangeRequest::class)->handle($this->asStaff(CHANGE_STAFF), $request, true);

    expect($location->refresh()->status)->toBe(LocationStatus::Active);
});

it('saves a new-state location at once when the setting is off', function () {
    app(UpdateSetting::class)->handle('system', 'partners.changes.review_new_state', false);
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);

    $location = app(SaveLocation::class)->handle($owner, $partner, null, new LocationData(
        name: 'Ade Pharmacy Kano', address: '3 Bompai Road, Kano', state: 'KN', hours: ['mon' => [['08:00', '20:00']]],
    ));

    expect($location->status)->toBe(LocationStatus::Active)->and(ChangeRequest::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuses staff without partners.changes.review', function () {
    $partner = $this->livePartner();
    $request = app(OpenChangeRequest::class)->handle($this->partnerUser($partner), $partner, ['legal_name' => 'Ade Stores Limited']);

    expect(fn () => app(DecideChangeRequest::class)->handle($this->asStaff(['core.admin.access', 'partners.partners.view']), $request, true))
        ->toThrow(AuthorizationException::class);
    $this->get('/admin/partners/changes')->assertForbidden();
});

it('audits field names and the decision, never the values', function () {
    $partner = $this->livePartner(['legal_name' => 'Ade Pharmacy Limited']);
    $request = app(OpenChangeRequest::class)->handle($this->partnerUser($partner), $partner, ['legal_name' => 'Ade Stores Limited']);

    app(DecideChangeRequest::class)->handle($this->asStaff(CHANGE_STAFF), $request, false, 'Send the CAC certificate that shows the new name.');

    $entries = AuditEntry::query()->where('action', 'like', 'partners.change_request.%')->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe(['partners.change_request.opened', 'partners.change_request.decided'])
        ->and($entries->last()->meta['fields'])->toBe(['legal_name'])
        ->and($entries->last()->meta['decision'])->toBe('declined')
        ->and(json_encode($entries->map->toArray()->all()))->not->toContain('Ade Stores')->not->toContain('CAC certificate');
});

it('lists pending requests and decides one from the admin view page', function () {
    $partner = $this->livePartner(['legal_name' => 'Ade Pharmacy Limited', 'tin' => '12345678', 'tin_hash' => 'x']);
    app(UpdateSetting::class)->handle('system', 'partners.changes.review_fields', ['legal_name', 'tax_number']);
    $request = app(OpenChangeRequest::class)->handle($this->partnerUser($partner), $partner, ['legal_name' => 'Ade Stores Limited', 'tax_number' => '87654321']);
    $this->asStaff(CHANGE_STAFF);

    Livewire::test(ListChangeRequests::class)->assertCanSeeTableRecords([$request])->assertSee('Legal name, Tax number');
    Livewire::test(ViewChangeRequest::class, ['record' => $request->ulid])
        ->assertSee('Ade Stores Limited')
        ->assertDontSee('87654321')->assertDontSee('12345678')
        ->assertSee('8765')
        ->callAction('approve')
        ->assertRedirect();

    expect($partner->refresh()->legal_name)->toBe('Ade Stores Limited')
        ->and($partner->tin)->toBe('87654321');
});
