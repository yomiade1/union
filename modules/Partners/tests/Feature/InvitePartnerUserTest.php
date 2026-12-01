<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\InvitePartnerUser;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Notifications\PartnerUserInvited;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    Notification::fake();
});

it('makes an invited partner account for a new email and mails a signed link', function () {
    $partner = $this->partner(['trading_name' => 'GreenCross Pharmacy']);
    $owner = $this->partnerUser($partner);

    $user = app(InvitePartnerUser::class)->handle($owner, $partner, 'Tunde Bello', ' Tunde@GreenCross.example', PartnerRoles::find(PartnerRoles::MANAGER));

    expect($user->type)->toBe(UserType::Partner)
        ->and($user->status)->toBe(UserStatus::Invited)
        ->and($user->email)->toBe('tunde@greencross.example')
        ->and($user->name)->toBe('Tunde Bello');
    $row = PartnerUser::query()->withoutGlobalScopes()->where('user_id', $user->id)->sole();
    expect($row->role_id)->toBe(PartnerRoles::find(PartnerRoles::MANAGER)->id)
        ->and($row->partner_id)->toBe($partner->id);
    Notification::assertSentTo($user, PartnerUserInvited::class, function (PartnerUserInvited $n) use ($user): bool {
        $mail = (string) $n->toMail($user)->render();

        return $n->url !== null && str_contains($n->url, 'signature=') && str_contains($n->url, $user->ulid)
            && str_contains($mail, 'GreenCross Pharmacy')
            && $n->signInUrl === url('/partner/login');
    });
});

it('adds the role to an existing partner account without a new account', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);
    $existing = $this->partnerUser($this->partner(), PartnerRoles::OWNER, ['email' => 'tunde@greencross.example']);

    $user = app(InvitePartnerUser::class)->handle($owner, $partner, 'Tunde Bello', 'tunde@greencross.example', PartnerRoles::find(PartnerRoles::CASHIER));

    expect($user->id)->toBe($existing->id)
        ->and(User::query()->where('email', 'tunde@greencross.example')->count())->toBe(1)
        ->and(PartnerUser::query()->withoutGlobalScopes()->where('user_id', $user->id)->count())->toBe(2);
    Notification::assertSentTo($user, PartnerUserInvited::class, fn (PartnerUserInvited $n): bool => $n->url === null);
});

it('refuses the email of a member account', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);
    $member = $this->member(['email' => 'member@example.test']);

    expect(fn () => app(InvitePartnerUser::class)->handle($owner, $partner, 'A Member', 'member@example.test', PartnerRoles::find(PartnerRoles::CASHIER)))
        ->toThrow(ValidationException::class);
    expect(PartnerUser::query()->withoutGlobalScopes()->where('user_id', $member->id)->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('writes an audit entry without the address', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);

    $user = app(InvitePartnerUser::class)->handle($owner, $partner, 'Tunde Bello', 'tunde@greencross.example', PartnerRoles::find(PartnerRoles::MANAGER));

    $entry = AuditEntry::query()->where('action', 'partners.partner_user.invited')->sole();
    expect($entry->after['new_account'])->toBeTrue()
        ->and($entry->after['email'])->not->toBe('tunde@greencross.example')
        ->and($entry->meta['user'])->toBe($user->ulid)
        ->and($entry->meta['role'])->toBe(PartnerRoles::MANAGER)
        ->and(json_encode([$entry->before, $entry->after, $entry->meta]))->not->toContain('tunde@greencross.example');
});
