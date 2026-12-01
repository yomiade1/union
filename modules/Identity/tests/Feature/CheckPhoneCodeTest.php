<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Actions\CheckPhoneCode;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Models\SignInCode;
use Modules\Identity\Models\User;

const PHONE_CHECK_NUMBER = '0806 600 1234';

/** Texts a code to PHONE_CHECK_NUMBER and returns it, read from the fake text message. */
function phoneCheckIssue(string $ip = '102.89.34.20'): string
{
    app(RequestSignInCode::class)->handle(PhoneNumber::parse(PHONE_CHECK_NUMBER), $ip, CodeChannel::Sms, 'en');
    $sent = test()->fakeSms()->sent();
    preg_match('/your code is (\d+)\./', end($sent)->text, $matches);

    return $matches[1];
}

function phoneCheckFailure(string $code, string $ip = '102.89.34.20'): CodeCheckFailed
{
    try {
        app(CheckPhoneCode::class)->handle(PhoneNumber::parse(PHONE_CHECK_NUMBER), $code, $ip);
    } catch (CodeCheckFailed $e) {
        return $e;
    }

    throw new RuntimeException('The check did not fail.');
}

function phoneCheckWrong(string $code): string
{
    return $code === '000000' ? '111111' : '000000';
}

it('passes the right code and marks the row used', function () {
    $code = phoneCheckIssue();

    app(CheckPhoneCode::class)->handle(PhoneNumber::parse(PHONE_CHECK_NUMBER), $code, '102.89.34.20');

    expect(SignInCode::query()->sole()->used_at)->not->toBeNull();
});

it('refuses a wrong, expired, used or over-tried code', function () {
    $code = phoneCheckIssue();
    $failed = phoneCheckFailure(phoneCheckWrong($code));
    expect($failed->reason)->toBe(CodeFailure::Wrong)
        ->and($failed->attemptsLeft)->toBe(4)
        ->and(SignInCode::query()->sole()->attempts)->toBe(1);

    app(CheckPhoneCode::class)->handle(PhoneNumber::parse(PHONE_CHECK_NUMBER), $code, '102.89.34.20');
    expect(phoneCheckFailure($code)->reason)->toBe(CodeFailure::NoCode);

    $this->travel(2)->minutes();
    $code = phoneCheckIssue();
    $this->travel(11)->minutes();
    expect(phoneCheckFailure($code)->reason)->toBe(CodeFailure::Expired);

    $code = phoneCheckIssue();
    foreach (range(1, 4) as $i) {
        phoneCheckFailure(phoneCheckWrong($code));
    }
    expect(phoneCheckFailure(phoneCheckWrong($code))->reason)->toBe(CodeFailure::TooManyAttempts)
        ->and(phoneCheckFailure($code)->reason)->toBe(CodeFailure::TooManyAttempts);
});

it('makes no user for a phone nobody has', function () {
    $code = phoneCheckIssue();

    app(CheckPhoneCode::class)->handle(PhoneNumber::parse(PHONE_CHECK_NUMBER), $code, '102.89.34.20');

    expect(User::query()->count())->toBe(0);
});

it('keeps to the per-IP check limit', function () {
    app(UpdateSetting::class)->handle('system', 'identity.code.checks_per_ip_per_minute', 2);
    $code = phoneCheckIssue();

    phoneCheckFailure(phoneCheckWrong($code), '102.89.34.99');
    phoneCheckFailure(phoneCheckWrong($code), '102.89.34.99');

    expect(phoneCheckFailure($code, '102.89.34.99')->reason)->toBe(CodeFailure::TooManyChecks)
        ->and(SignInCode::query()->sole()->used_at)->toBeNull();
});
