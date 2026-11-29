<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Notifications\SignInLocked;
use Modules\Identity\Panels\Admin\Pages\Login;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Notification::fake();
});

function signIn(string $email, string $password): Testable
{
    return Livewire::test(Login::class)
        ->fillForm(['email' => $email, 'password' => $password])
        ->call('authenticate');
}

it('audits a sign-in and records when the user was last seen', function () {
    $user = $this->staff(['core.admin.access'], ['email' => 'ada@example.com', 'app_authentication_secret' => null]);

    signIn('ada@example.com', 'password')->assertHasNoFormErrors();

    expect(auth()->id())->toBe($user->id)
        ->and($user->refresh()->last_seen_at)->not->toBeNull();

    $entry = AuditEntry::query()->where('action', 'identity.signin.succeeded')->sole();
    expect($entry->actor_id)->toBe($user->id);
});

it('audits a failed sign-in with the email masked', function () {
    $user = $this->staff(['core.admin.access'], ['email' => 'ada@example.com']);

    signIn('ada@example.com', 'wrong password')->assertHasFormErrors(['email']);

    $entry = AuditEntry::query()->where('action', 'identity.signin.failed')->sole();
    expect($entry->meta['email'])->not->toBe('ada@example.com')
        ->and($entry->meta['email'])->toContain('*')
        ->and($entry->subject_id)->toBe((string) $user->id)
        ->and(json_encode($entry->toArray()))->not->toContain('ada@example.com');
});

it('locks the account for 15 minutes after 5 failures and emails the user', function () {
    $user = $this->staff(['core.admin.access'], ['email' => 'ada@example.com', 'app_authentication_secret' => null]);

    foreach (range(1, 5) as $attempt) {
        signIn('ada@example.com', 'wrong password')->assertHasFormErrors(['email']);
    }

    Notification::assertSentTo($user, SignInLocked::class);
    expect(AuditEntry::query()->where('action', 'identity.signin.locked')->count())->toBe(1);

    // Past the per-minute rate limits, but inside the lock: the right password is refused.
    $this->travel(2)->minutes();
    signIn('ada@example.com', 'password')->assertHasFormErrors(['email']);
    expect(auth()->check())->toBeFalse();

    $this->travel(15)->minutes();
    signIn('ada@example.com', 'password')->assertHasNoFormErrors();
    expect(auth()->id())->toBe($user->id);
});

it('counts sign-in attempts against the staff-login limit', function () {
    $this->staff(['core.admin.access'], ['email' => 'ada@example.com']);

    foreach (range(1, 5) as $attempt) {
        signIn('nobody@example.com', 'wrong password');
    }

    signIn('nobody@example.com', 'wrong password')->assertHasFormErrors(['email']);

    expect(AuditEntry::query()->where('action', 'identity.signin.failed')->count())->toBe(5);
});

it('refuses suspended staff at sign-in', function () {
    $this->staff(['core.admin.access'], ['email' => 'ada@example.com', 'status' => 'suspended']);

    signIn('ada@example.com', 'password')->assertHasFormErrors(['email']);

    expect(auth()->check())->toBeFalse();
});

it('writes no audit entry for a member sign-in but records when they were last seen', function () {
    $member = $this->member();

    auth()->login($member);

    expect(AuditEntry::query()->where('action', 'identity.signin.succeeded')->count())->toBe(0)
        ->and($member->refresh()->last_seen_at)->not->toBeNull();
});
