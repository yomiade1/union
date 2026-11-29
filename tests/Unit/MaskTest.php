<?php

declare(strict_types=1);

use App\Support\Security\Mask;

test('phone', function () {
    expect(Mask::phone('08034127756'))->toBe('0803****756')
        ->and(Mask::phone('+2348034127756'))->toBe('+234803****756')
        ->and(Mask::phone('123'))->toBe('••••');
});

test('email', function () {
    expect(Mask::email('ada@example.com'))->toBe('a**@example.com')
        ->and(Mask::email('not-an-email'))->toBe('••••');
});

test('secret', function () {
    expect(Mask::secret())->toBe('••••');
});

test('sensitive keys', function () {
    expect(Mask::isSensitiveKey('password'))->toBeTrue()
        ->and(Mask::isSensitiveKey('Authorization'))->toBeTrue()
        ->and(Mask::isSensitiveKey('api_key'))->toBeTrue()
        ->and(Mask::isSensitiveKey('name'))->toBeFalse();
});
