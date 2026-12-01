<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Notifications\PartnerApplicationReceived;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PartnerApplications;

uses(PartnerApplications::class);

beforeEach(function () {
    Notification::fake();
    $this->readyForPartnerApplications();
});

it('makes the account, the draft partner, its primary brand and the owner row', function () {
    $this->post('/partners/apply', $this->partnerApplication())->assertRedirect('/partners/confirm');

    $user = User::query()->sole();
    expect($user->type)->toBe(UserType::Partner)
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->email)->toBe('ngozi@greencross.example')
        ->and($user->name)->toBe('Ngozi Okafor')
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->phone_e164)->toBeNull()
        ->and($user->phone_hash)->toBeNull();

    $partner = Partner::query()->sole();
    expect($partner->status)->toBe(PartnerStatus::Draft)
        ->and($partner->trading_name)->toBe('GreenCross Pharmacy')
        ->and($partner->type?->slug)->toBe('local_business')
        ->and($partner->category?->slug)->toBe('pharmacy')
        ->and($partner->state)->toBe('LA')
        ->and($partner->locations_estimate)->toBe(2)
        ->and($partner->contact_name)->toBe('Ngozi Okafor')
        ->and($partner->contact_email)->toBe('ngozi@greencross.example')
        ->and($partner->contact_phone_e164)->toBe('+2348034127756')
        ->and($partner->contact_phone_hash)->toBe(PhoneNumber::parse('08034127756')->hash())
        ->and($partner->contact_phone_confirmed_at)->toBeNull();

    $brand = PartnerBrand::query()->sole();
    expect($brand->partner_id)->toBe($partner->id)
        ->and($brand->is_primary)->toBeTrue()
        ->and($brand->name)->toBe('GreenCross Pharmacy')
        ->and($brand->slug)->toBe('greencross-pharmacy');

    $row = PartnerUser::query()->withoutGlobalScopes()->sole();
    expect($row->user_id)->toBe($user->id)
        ->and($row->role_id)->toBe(PartnerRoles::find(PartnerRoles::OWNER)->id)
        ->and(PartnerAccess::allows($user, 'partners.business.manage', $partner))->toBeTrue();
});

it('leaves nothing behind when a step fails', function () {
    Role::query()->where('name', PartnerRoles::OWNER)->delete();

    $this->withoutExceptionHandling();
    expect(fn () => $this->post('/partners/apply', $this->partnerApplication()))->toThrow(Exception::class);

    expect(User::query()->count())->toBe(0)
        ->and(Partner::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(PartnerBrand::query()->withoutGlobalScopes()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('stores the password hashed, never as typed', function () {
    $this->post('/partners/apply', $this->partnerApplication());

    $stored = (string) User::query()->sole()->getRawOriginal('password');
    expect($stored)->not->toBe('pharmacy-2026-ok')
        ->and(Hash::isHashed($stored))->toBeTrue()
        ->and(Hash::check('pharmacy-2026-ok', $stored))->toBeTrue();
});

it('signs the person in on the web guard and sends them to confirm', function () {
    $this->post('/partners/apply', $this->partnerApplication())->assertRedirect('/partners/confirm');

    $this->assertAuthenticatedAs(User::query()->sole(), 'web');
    expect(Auth::guard('web')->id())->toBe(User::query()->sole()->id);
});

it('audits the application without the email or phone', function () {
    $this->post('/partners/apply', $this->partnerApplication());

    $user = User::query()->sole();
    $entry = AuditEntry::query()->where('action', 'partners.partner.applied')->sole();
    expect($entry->actor_id)->toBe($user->id)
        ->and($entry->subject_id)->toBe((string) Partner::query()->sole()->id)
        ->and($entry->after)->toEqual(['state' => 'LA', 'status' => 'draft', 'type' => 'local_business']);

    $json = json_encode([$entry->before, $entry->after, $entry->meta]);
    expect($json)->not->toContain('greencross.example')->not->toContain('7756')->not->toContain('Ngozi');
});

it('tells staff who review applications, and nobody else', function () {
    $reviewer = $this->staff(['core.admin.access', 'partners.applications.review']);
    $other = $this->staff(['core.admin.access']);
    $suspended = $this->staff(['core.admin.access', 'partners.applications.review'], ['status' => UserStatus::Suspended]);

    $this->post('/partners/apply', $this->partnerApplication());

    $partner = Partner::query()->sole();
    Notification::assertSentTo($reviewer, PartnerApplicationReceived::class, function (PartnerApplicationReceived $notice) use ($partner, $reviewer): bool {
        $data = $notice->toArray($reviewer);
        expect($data)->toBe(['partner' => $partner->ulid, 'name' => 'GreenCross Pharmacy', 'type' => 'local_business', 'state' => 'LA'])
            ->and($notice->queue)->toBe('messages');

        return true;
    });
    Notification::assertNotSentTo($other, PartnerApplicationReceived::class);
    Notification::assertNotSentTo($suspended, PartnerApplicationReceived::class);
});

it('keeps contact details out of the notice', function () {
    $reviewer = $this->staff(['core.admin.access', 'partners.applications.review']);

    $this->post('/partners/apply', $this->partnerApplication());

    Notification::assertSentTo($reviewer, PartnerApplicationReceived::class, function (PartnerApplicationReceived $notice) use ($reviewer): bool {
        $mail = $notice->toMail($reviewer);
        $text = json_encode([$notice->toArray($reviewer), $mail->subject, $mail->introLines]);
        expect($text)->not->toContain('greencross.example')->not->toContain('7756')->not->toContain('Ngozi')
            ->and($text)->toContain('GreenCross Pharmacy');

        return true;
    });
});
