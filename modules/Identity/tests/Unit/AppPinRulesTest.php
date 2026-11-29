<?php

declare(strict_types=1);

use Modules\Identity\Support\AppPinRules;

it('rejects PINs that are too short or too long', function (string $pin) {
    expect(AppPinRules::validate($pin))->toBe('identity.pin.errors.length');
})->with(['123', '5902741', '']);

it('rejects letters', function (string $pin) {
    expect(AppPinRules::validate($pin))->toBe('identity.pin.errors.length');
})->with(['48a1', 'abcd', '48 31']);

it('rejects PINs that are easy to guess', function (string $pin) {
    expect(AppPinRules::validate($pin))->toBe('identity.pin.errors.weak');
})->with(['1111', '1234', '6543', '0000', '987654', '345678']);

it('accepts other PINs', function (string $pin) {
    expect(AppPinRules::validate($pin))->toBeNull();
})->with(['4831', '590274', '1235', '2468']);
