<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\CreatePartnerOnBehalf;
use Modules\Partners\Actions\InviteToFinish;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SaveLocation;
use Modules\Partners\Actions\SignPartnerAgreement;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Data\AssistedPartnerData;
use Modules\Partners\Data\LocationData;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Jobs\BuildAgreementPdf;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Notifications\PartnerInvitedToFinish;
use Modules\Partners\Notifications\PartnerUserInvited;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\ViewPartner;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;
use Tests\Concerns\PartnerAgreements;
use Tests\Concerns\PartnerApplications;

uses(PartnerApplications::class, PartnerAgreements::class);

beforeEach(function () {
    $this->readyForPartnerApplications();
    Notification::fake();
    Queue::fake([BuildAgreementPdf::class]);
    $this->sms = $this->fakeSms();
    $this->manager = $this->staff(['core.admin.access', 'partners.partners.manage', 'partners.partners.view']);
    $this->partnerRecord = app(CreatePartnerOnBehalf::class)->handle($this->manager, new AssistedPartnerData(
        businessName: 'Mama Put Kitchen',
        type: 'local_business',
        category: 'restaurants',
        state: 'LA',
        locations: '1',
        contactName: 'Chidinma Obi',
        phone: '0803 555 0101',
        email: 'chidinma@mamaput.example',
    ));
});

function assistedRow(Partner $partner, string $key): PartnerRequirement
{
    return PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)->where('requirement_key', $key)->sole();
}

function staffFillsIn(User $staff, Partner $partner): void
{
    app(SaveBusinessField::class)->handle($staff, $partner, PartnerField::LegalName, 'Mama Put Kitchen Limited');
    app(SaveLocation::class)->handle($staff, $partner, null, new LocationData(
        name: 'Mama Put Yaba',
        address: '12 Herbert Macaulay Way, Yaba',
        state: 'LA',
        hours: ['mon' => [['08:00', '20:00']], 'tue' => [['08:00', '20:00']]],
    ));
}

function invitedToFinishUrl(User $user, int $nth = 0): string
{
    $urls = [];
    Notification::assertSentTo($user, PartnerInvitedToFinish::class, function (PartnerInvitedToFinish $notice) use (&$urls): bool {
        $urls[] = $notice->url;

        return true;
    });

    return (string) ($urls[$nth] ?? '');
}

it('lets staff fill in business details and a location, marked as done by our team', function () {
    $partner = $this->partnerRecord;
    staffFillsIn($this->manager, $partner);

    $details = assistedRow($partner, 'business_details');
    $locations = assistedRow($partner, 'locations');
    expect($details->status)->toBe(RequirementStatus::Submitted)
        ->and($details->completed_by_user_id)->toBe($this->manager->id)
        ->and($locations->status)->toBe(RequirementStatus::Passed)
        ->and($locations->completed_by_user_id)->toBe($this->manager->id)
        ->and(Checklist::for($partner->refresh())->find('business_details')?->byStaff)->toBeTrue()
        ->and(Checklist::for($partner)->find('locations')?->byStaff)->toBeTrue();
});

it('refuses staff saving business details of a partner that applied itself, or one already sent', function () {
    $selfApplied = $this->partner();
    expect(fn () => app(SaveBusinessField::class)->handle($this->manager, $selfApplied, PartnerField::LegalName, 'Own Words Limited'))
        ->toThrow(AuthorizationException::class);

    $this->partnerRecord->forceFill(['status' => 'submitted'])->save();
    expect(fn () => app(SaveBusinessField::class)->handle($this->manager, $this->partnerRecord, PartnerField::LegalName, 'Late Limited'))
        ->toThrow(AuthorizationException::class);
});

it('invites an owner who sets a password, signs in, confirms the phone, sees what our team did and finishes', function () {
    $partner = $this->partnerRecord;
    staffFillsIn($this->manager, $partner);
    $agreement = $this->partnerAgreement();

    $owner = app(InviteToFinish::class)->handle($this->manager, $partner, 'Chidinma Obi', 'Chidinma@MamaPut.example');

    expect($owner->type)->toBe(UserType::Partner)
        ->and($owner->status)->toBe(UserStatus::Invited)
        ->and($owner->email)->toBe('chidinma@mamaput.example')
        ->and(PartnerAccess::roleOf($owner, $partner)?->name)->toBe(PartnerRoles::OWNER);
    Notification::assertNotSentTo($owner, PartnerUserInvited::class);
    Notification::assertSentTo($owner, PartnerInvitedToFinish::class, function (PartnerInvitedToFinish $notice) use ($owner): bool {
        $mail = $notice->toMail($owner);

        return str_starts_with((string) $mail->subject, 'Finish setting up Mama Put Kitchen on ')
            && in_array('Our partner team has started your application. Check what we filled in, add the rest and sign the agreement yourself.', $mail->introLines, true)
            && $mail->actionText === 'Set your password'
            && str_contains((string) $mail->actionUrl, '/invitation/'.$owner->ulid);
    });

    // The owner sets a password from the email.
    $this->post(invitedToFinishUrl($owner), ['password' => 'mama-put-2027-ok', 'password_confirmation' => 'mama-put-2027-ok'])
        ->assertRedirect('/partner/login');
    expect($owner->refresh()->status)->toBe(UserStatus::Active)
        ->and($partner->refresh()->handed_over_at)->toBeNull();

    // Signing in hands the partner over (once).
    Auth::login($owner);
    $handedOver = $partner->refresh()->handed_over_at;
    expect($handedOver)->not->toBeNull();
    $this->travel(5)->minutes();
    Auth::login($owner);
    expect($partner->refresh()->handed_over_at?->equalTo($handedOver))->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'partners.partner.handed_over')->sole()->meta)
        ->toEqual(['partner' => $partner->ulid, 'user' => $owner->ulid]);

    // An authenticator app (as the sign-in would set up), then the contact phone our team typed.
    $owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'app_authentication_recovery_codes' => []])->save();
    $this->actingAs($owner);
    Filament::setCurrentPanel(Filament::getPanel('partner'));
    $this->get('/partner/'.$partner->ulid)->assertRedirect('/partners/confirm');
    $this->get('/partners/confirm')->assertOk();
    $sent = $this->sms->sent();
    preg_match('/your code is (\d+)\./', end($sent)->text, $code);
    $this->post('/partners/confirm/phone', ['code' => $code[1]])->assertRedirect();
    expect($partner->refresh()->contact_phone_confirmed_at)->not->toBeNull();

    $this->get('/partner/'.$partner->ulid)->assertOk()
        ->assertSee('Our team filled this in. Check it is right.')
        ->assertSee('Partner agreement');

    // Staff never sign (PTR-13); the owner does.
    expect(fn () => app(SignPartnerAgreement::class)->handle($this->manager, $partner, $agreement, 'Staff Person', true, '10.0.0.1', null, 'en'))
        ->toThrow(AuthorizationException::class);
    app(SignPartnerAgreement::class)->handle($owner, $partner, $agreement, 'Chidinma Obi', true, '102.89.4.17', null, 'en');
    expect(assistedRow($partner, 'agreement')->status)->toBe(RequirementStatus::Passed)
        ->and(assistedRow($partner, 'agreement')->completed_by_user_id)->not->toBe($this->manager->id);
});

it('audits the invite with the email masked', function () {
    $owner = app(InviteToFinish::class)->handle($this->manager, $this->partnerRecord, 'Chidinma Obi', 'chidinma@mamaput.example');

    $entry = AuditEntry::query()->where('action', 'partners.partner.invited_to_finish')->sole();
    expect($entry->meta)->toEqual(['partner' => $this->partnerRecord->ulid, 'user' => $owner->ulid])
        ->and($entry->after['email'])->not->toBe('chidinma@mamaput.example')
        ->and($entry->after['email'])->toContain('*');
});

it('refuses to invite for a partner that applied itself or was already sent', function () {
    expect(fn () => app(InviteToFinish::class)->handle($this->manager, $this->partner(), 'Ade Bello', 'ade@example.com'))
        ->toThrow(LogicException::class);

    $this->partnerRecord->forceFill(['status' => 'submitted'])->save();
    expect(fn () => app(InviteToFinish::class)->handle($this->manager, $this->partnerRecord, 'Chidinma Obi', 'chidinma@mamaput.example'))
        ->toThrow(LogicException::class);
});

it('refuses staff without partners.partners.manage', function () {
    $viewer = $this->staff(['core.admin.access', 'partners.partners.view']);

    expect(fn () => app(InviteToFinish::class)->handle($viewer, $this->partnerRecord, 'Chidinma Obi', 'chidinma@mamaput.example'))
        ->toThrow(AuthorizationException::class);
});

it('resends a fresh link to the same invited account', function () {
    $owner = app(InviteToFinish::class)->handle($this->manager, $this->partnerRecord, 'Chidinma Obi', 'chidinma@mamaput.example');
    $this->travel(1)->hours();

    $again = app(InviteToFinish::class)->resend($this->manager, $this->partnerRecord);

    expect($again->id)->toBe($owner->id);
    Notification::assertSentToTimes($owner, PartnerInvitedToFinish::class, 2);
    expect(invitedToFinishUrl($owner, 1))->not->toBe(invitedToFinishUrl($owner, 0));
});

it('invites and resends from the partner page', function () {
    $this->actingAs($this->manager);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(ViewPartner::class, ['record' => $this->partnerRecord->ulid])
        ->assertActionVisible('inviteToFinish')
        ->assertActionHidden('resendInvite')
        ->callAction('inviteToFinish', data: ['name' => 'Chidinma Obi', 'email' => 'chidinma@mamaput.example'])
        ->assertHasNoActionErrors();
    $owner = User::query()->where('email', 'chidinma@mamaput.example')->sole();
    Notification::assertSentToTimes($owner, PartnerInvitedToFinish::class, 1);

    Livewire::test(ViewPartner::class, ['record' => $this->partnerRecord->ulid])
        ->assertActionVisible('resendInvite')
        ->callAction('resendInvite');
    Notification::assertSentToTimes($owner, PartnerInvitedToFinish::class, 2);
});

it('lets staff edit the details of an assisted draft from the details page, and nobody else', function () {
    $this->actingAs($this->manager);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $url = Modules\Partners\Panels\Admin\Resources\PartnerResource::getUrl('details', ['record' => $this->partnerRecord]);

    $this->get($url)->assertOk()->assertSee('Legal name')->assertSee('Save details');
    Livewire::test(Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\EditPartnerDetails::class, ['record' => $this->partnerRecord->ulid])
        ->set('data.legal_name', 'Mama Put Kitchen Limited')
        ->set('data.owner_name', 'Chidinma Obi')
        ->set('data.owner_role', 'owner')
        ->call('save')
        ->assertHasNoErrors();
    expect($this->partnerRecord->refresh()->legal_name)->toBe('Mama Put Kitchen Limited')
        ->and(assistedRow($this->partnerRecord, 'owner')->completed_by_user_id)->toBe($this->manager->id);

    $this->partnerRecord->forceFill(['status' => 'submitted'])->save();
    $this->get($url)->assertForbidden();
});
