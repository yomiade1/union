<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Actions\InviteStaff;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Exceptions\ReauthenticationRequired;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\StaffInvited;
use Modules\Identity\Support\Reauthentication;

beforeEach(function () {
    Notification::fake();
});

function inviteAs(User $actor, string $email = 'ngozi@example.com'): User
{
    app(Reauthentication::class)->confirm($actor, 'password');

    return app(InviteStaff::class)->handle($actor, 'Ngozi Eze', $email);
}

function invitationUrl(User $user): string
{
    $url = null;
    Notification::assertSentTo($user, StaffInvited::class, function (StaffInvited $notification) use (&$url): bool {
        $url = $notification->url;

        return true;
    });

    return (string) $url;
}

it('needs identity.staff.manage to invite', function () {
    inviteAs($this->staff(['core.admin.access']));
})->throws(AuthorizationException::class);

it('needs a recent password check to invite', function () {
    $actor = $this->staff(['core.admin.access', 'identity.staff.manage']);

    app(InviteStaff::class)->handle($actor, 'Ngozi Eze', 'ngozi@example.com');
})->throws(ReauthenticationRequired::class);

it('asks again for the password after 10 minutes', function () {
    $actor = $this->staff(['identity.staff.manage']);
    app(Reauthentication::class)->confirm($actor, 'password');

    $this->travel(11)->minutes();

    expect(app(Reauthentication::class)->isRecent())->toBeFalse();
});

it('creates an invited staff user and emails a signed link', function () {
    $invited = inviteAs($this->staff(['identity.staff.manage']));

    expect($invited->status)->toBe(UserStatus::Invited)
        ->and($invited->password)->toBeNull()
        ->and(invitationUrl($invited))->toContain('/invitation/'.$invited->ulid)->toContain('signature=');

    $entry = AuditEntry::query()->where('action', 'identity.staff.invited')->sole();
    expect($entry->after['email'])->not->toBe('ngozi@example.com');

    $this->get(invitationUrl($invited))->assertOk()->assertSee('Set your password');
});

it('rejects an expired link', function () {
    $invited = inviteAs($this->staff(['identity.staff.manage']));
    $url = invitationUrl($invited);

    $this->travel(73)->hours();

    $this->get($url)->assertForbidden();
});

it('rejects a changed link', function () {
    $invited = inviteAs($this->staff(['identity.staff.manage']));
    $url = invitationUrl($invited);

    $this->get(str_replace('signature=', 'signature=0', $url))->assertForbidden();

    $other = User::factory()->invited()->create();
    $this->get(str_replace($invited->ulid, $other->ulid, $url))->assertForbidden();
});

it('sets the password and activates the account', function () {
    $invited = inviteAs($this->staff(['identity.staff.manage']));

    $this->post(invitationUrl($invited), ['password' => 'river stone 2026', 'password_confirmation' => 'river stone 2026'])
        ->assertRedirect('/admin/login');

    $invited->refresh();
    expect($invited->status)->toBe(UserStatus::Active)
        ->and($invited->email_verified_at)->not->toBeNull()
        ->and(Hash::check('river stone 2026', (string) $invited->password))->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'identity.invitation.accepted')->count())->toBe(1);

    // The link works once.
    $this->get(invitationUrl($invited))->assertForbidden();
});

it('rejects a weak password', function () {
    $invited = inviteAs($this->staff(['identity.staff.manage']));

    $this->from(invitationUrl($invited))
        ->post(invitationUrl($invited), ['password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHasErrors('password');

    expect($invited->refresh()->status)->toBe(UserStatus::Invited);
});

it('sends a partner account that sets its password to the partner sign-in', function () {
    $invited = User::factory()->invited()->create(['type' => Modules\Identity\Enums\UserType::Partner]);

    $this->post(InviteStaff::url($invited), ['password' => 'river stone 2026', 'password_confirmation' => 'river stone 2026'])
        ->assertRedirect('/partner/login');

    expect($invited->refresh()->status)->toBe(UserStatus::Active);
});
