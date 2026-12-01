<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Actions\CheckEmailCode;
use Modules\Identity\Actions\SendEmailCode;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Codes\CodeRefusal;
use Modules\Identity\Codes\CodeRequestRefused;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\EmailCodeNotice;

beforeEach(function () {
    Notification::fake();
});

function emailCodeUser(): User
{
    return User::factory()->unverified()->create(['type' => UserType::Partner, 'email' => 'ada@shop.example']);
}

/** Sends a code to $user and returns it, read from the faked notice. */
function sendEmailCodeTo(User $user): string
{
    app(SendEmailCode::class)->handle($user);
    $code = null;
    Notification::assertSentTo($user, EmailCodeNotice::class, function (EmailCodeNotice $notice) use (&$code): bool {
        $code = $notice->code;

        return true;
    });

    return (string) $code;
}

function emailCodeFailure(Closure $fn): CodeCheckFailed
{
    try {
        $fn();
    } catch (CodeCheckFailed $e) {
        return $e;
    }

    throw new RuntimeException('The check did not fail.');
}

function emailCodeRefusal(Closure $fn): CodeRequestRefused
{
    try {
        $fn();
    } catch (CodeRequestRefused $e) {
        return $e;
    }

    throw new RuntimeException('The code was sent.');
}

it('mails a 6-digit code and keeps only its hash', function () {
    $user = emailCodeUser();
    $code = sendEmailCodeTo($user);

    expect($code)->toMatch('/^\d{6}$/');
    Notification::assertSentTo($user, EmailCodeNotice::class, function (EmailCodeNotice $notice, array $channels) use ($user, $code): bool {
        $mail = $notice->toMail($user);
        expect($channels)->toBe(['mail'])
            ->and($notice->queue)->toBe('critical')
            ->and($notice)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldBeEncrypted::class)
            ->and($mail->subject)->toBe('Your '.brand('name').' code')
            ->and($mail->introLines[0])->toBe("Your code is {$code}. It expires in 10 minutes. We will never call to ask for this code.");

        return true;
    });

    $stored = Cache::get(SendEmailCode::KEY.$user->ulid);
    expect($stored)->toBeArray()
        ->and($stored['attempts'])->toBe(0)
        ->and(json_encode($stored))->not->toContain($code);
});

it('refuses a new code too soon, and past the daily cap', function () {
    $user = emailCodeUser();
    sendEmailCodeTo($user);

    $refused = emailCodeRefusal(fn () => app(SendEmailCode::class)->handle($user));
    expect($refused->reason)->toBe(CodeRefusal::ResendTooSoon)
        ->and($refused->retryAfter)->toBeGreaterThan(0);

    app(UpdateSetting::class)->handle('system', 'identity.email_code.daily_cap', 2);
    $this->travel(61)->seconds();
    sendEmailCodeTo($user);
    $this->travel(61)->seconds();

    expect(emailCodeRefusal(fn () => app(SendEmailCode::class)->handle($user))->reason)->toBe(CodeRefusal::DailyCapEmail);
});

it('counts a wrong code and says how many tries are left', function () {
    $user = emailCodeUser();
    $code = sendEmailCodeTo($user);
    $wrong = $code === '000000' ? '111111' : '000000';

    $failed = emailCodeFailure(fn () => app(CheckEmailCode::class)->handle($user, $wrong));
    expect($failed->reason)->toBe(CodeFailure::Wrong)
        ->and($failed->attemptsLeft)->toBe(4)
        ->and(Cache::get(SendEmailCode::KEY.$user->ulid)['attempts'])->toBe(1)
        ->and($user->refresh()->email_verified_at)->toBeNull();
});

it('refuses an expired code and one tried too many times', function () {
    $user = emailCodeUser();
    $code = sendEmailCodeTo($user);
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 4) as $i) {
        emailCodeFailure(fn () => app(CheckEmailCode::class)->handle($user, $wrong));
    }
    expect(emailCodeFailure(fn () => app(CheckEmailCode::class)->handle($user, $wrong))->reason)->toBe(CodeFailure::TooManyAttempts)
        ->and(emailCodeFailure(fn () => app(CheckEmailCode::class)->handle($user, $code))->reason)->toBe(CodeFailure::TooManyAttempts);

    $other = User::factory()->unverified()->create(['type' => UserType::Partner]);
    $otherCode = sendEmailCodeTo($other);
    $this->travel(9)->minutes();
    Cache::put(SendEmailCode::KEY.$other->ulid, ['expires_at' => now()->subSecond()->getTimestamp()] + Cache::get(SendEmailCode::KEY.$other->ulid), 600);
    expect(emailCodeFailure(fn () => app(CheckEmailCode::class)->handle($other, $otherCode))->reason)->toBe(CodeFailure::Expired);

    $none = User::factory()->unverified()->create(['type' => UserType::Partner]);
    expect(emailCodeFailure(fn () => app(CheckEmailCode::class)->handle($none, '123456'))->reason)->toBe(CodeFailure::NoCode);
});

it('confirms the email for the right code and audits it without the code', function () {
    $user = emailCodeUser();
    $code = sendEmailCodeTo($user);

    app(CheckEmailCode::class)->handle($user, $code);

    expect($user->refresh()->email_verified_at)->not->toBeNull()
        ->and(Cache::get(SendEmailCode::KEY.$user->ulid))->toBeNull();
    $entry = AuditEntry::query()->where('action', 'identity.email.confirmed')->sole();
    expect($entry->actor_id)->toBe($user->id)
        ->and(json_encode([$entry->before, $entry->after, $entry->meta]))->not->toContain($code);

    expect(emailCodeFailure(fn () => app(CheckEmailCode::class)->handle($user, $code))->reason)->toBe(CodeFailure::NoCode);
});

it('never writes the code to the log', function () {
    Log::spy();
    $user = emailCodeUser();
    $code = sendEmailCodeTo($user);
    emailCodeFailure(fn () => app(CheckEmailCode::class)->handle($user, $code === '000000' ? '111111' : '000000'));
    app(CheckEmailCode::class)->handle($user, $code);

    foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log'] as $level) {
        Log::shouldNotHaveReceived($level, [Mockery::on(fn ($message): bool => str_contains((string) json_encode($message), $code))]);
    }
});
