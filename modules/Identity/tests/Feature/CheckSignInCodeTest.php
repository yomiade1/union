<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Actions\CheckSignInCode;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\SignInCode;
use Modules\Identity\Models\User;

const CHECK_PHONE = '0803 412 7756';

/** Requests a code for CHECK_PHONE and returns it, read from the fake text message. */
function issueCode(string $ip = '102.89.34.10'): string
{
    app(RequestSignInCode::class)->handle(PhoneNumber::parse(CHECK_PHONE), $ip, CodeChannel::Sms, 'en');
    $sent = test()->fakeSms()->sent();
    preg_match('/your code is (\d+)\./', end($sent)->text, $matches);

    return $matches[1];
}

function checkCode(string $code, string $ip = '102.89.34.10', string $locale = 'en'): User
{
    return app(CheckSignInCode::class)->handle(PhoneNumber::parse(CHECK_PHONE), $code, $ip, $locale);
}

function checkFailure(Closure $check): CodeCheckFailed
{
    try {
        $check();
    } catch (CodeCheckFailed $e) {
        return $e;
    }

    throw new RuntimeException('The check did not fail.');
}

function wrongCode(string $code): string
{
    return $code === '000000' ? '111111' : '000000';
}

function memberWithPhone(array $attributes = []): User
{
    $user = User::factory()->member()->create($attributes);
    $user->setPhone(PhoneNumber::parse(CHECK_PHONE));
    $user->save();

    return $user;
}

it('creates a member for the right code and marks the code used', function () {
    $code = issueCode();

    $user = checkCode($code, locale: 'yo');

    expect($user->type)->toBe(UserType::Member)
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->name)->toBeNull()
        ->and($user->phone_e164)->toBe('+2348034127756')
        ->and($user->phone_hash)->toBe(PhoneNumber::parse(CHECK_PHONE)->hash())
        ->and($user->locale)->toBe('yo')
        ->and($user->exists)->toBeTrue()
        ->and(SignInCode::query()->sole()->used_at)->not->toBeNull();
});

it('refuses a second use', function () {
    $code = issueCode();
    checkCode($code);

    expect(checkFailure(fn () => checkCode($code))->reason)->toBe(CodeFailure::NoCode);
});

it('refuses when no code was asked for', function () {
    expect(checkFailure(fn () => checkCode('123456'))->reason)->toBe(CodeFailure::NoCode);
});

it('counts a wrong code and says how many tries are left', function () {
    $code = issueCode();

    $failed = checkFailure(fn () => checkCode(wrongCode($code)));

    expect($failed->reason)->toBe(CodeFailure::Wrong)
        ->and($failed->attemptsLeft)->toBe(4)
        ->and(SignInCode::query()->sole()->attempts)->toBe(1);
});

it('gives TooManyAttempts on the fifth wrong code and then refuses the right one', function () {
    $code = issueCode();
    foreach (range(1, 4) as $try) {
        expect(checkFailure(fn () => checkCode(wrongCode($code)))->attemptsLeft)->toBe(5 - $try);
    }

    $fifth = checkFailure(fn () => checkCode(wrongCode($code)));
    expect($fifth->reason)->toBe(CodeFailure::TooManyAttempts)
        ->and($fifth->attemptsLeft)->toBe(0)
        ->and(checkFailure(fn () => checkCode($code))->reason)->toBe(CodeFailure::TooManyAttempts)
        ->and(User::query()->count())->toBe(0);
});

it('expires after 10 minutes', function () {
    $code = issueCode();
    $this->travel(10)->minutes();
    $this->travel(1)->seconds();

    expect(checkFailure(fn () => checkCode($code))->reason)->toBe(CodeFailure::Expired);
});

it('returns an existing member without making another', function () {
    $member = memberWithPhone();

    $user = checkCode(issueCode());

    expect($user->is($member))->toBeTrue()
        ->and(User::query()->count())->toBe(1);
});

it('refuses a suspended member', function () {
    memberWithPhone(['status' => UserStatus::Suspended]);

    expect(checkFailure(fn () => checkCode(issueCode()))->reason)->toBe(CodeFailure::AccountSuspended);
});

it('refuses a closed (soft-deleted) account', function () {
    memberWithPhone()->delete();

    expect(checkFailure(fn () => checkCode(issueCode()))->reason)->toBe(CodeFailure::AccountClosed)
        ->and(User::withTrashed()->count())->toBe(1);
});

it('refuses a staff phone number', function () {
    $staff = User::factory()->create();
    $staff->setPhone(PhoneNumber::parse(CHECK_PHONE));
    $staff->save();

    expect(checkFailure(fn () => checkCode(issueCode()))->reason)->toBe(CodeFailure::NotMemberAccount);
});

it('limits checks per IP address per minute', function () {
    app(UpdateSetting::class)->handle('system', 'identity.code.checks_per_ip_per_minute', 3);
    $code = issueCode();
    foreach (range(1, 3) as $try) {
        checkFailure(fn () => checkCode(wrongCode($code)));
    }

    $limited = checkFailure(fn () => checkCode($code));
    expect($limited->reason)->toBe(CodeFailure::TooManyChecks)
        ->and($limited->attemptsLeft)->toBeNull()
        ->and(SignInCode::query()->sole()->attempts)->toBe(3);

    // Another IP address can still check.
    expect(checkCode($code, '41.58.1.1'))->toBeInstanceOf(User::class);
});

it('has a message key for every reason', function () {
    foreach (CodeFailure::cases() as $case) {
        expect($case->messageKey())->toStartWith('identity.codes.failed.');
    }
    foreach (Modules\Identity\Codes\CodeRefusal::cases() as $case) {
        expect($case->messageKey())->toStartWith('identity.codes.refused.');
    }
});
