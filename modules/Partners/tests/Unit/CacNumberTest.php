<?php

declare(strict_types=1);

use Modules\Partners\Enums\CacType;
use Modules\Partners\Support\CacNumber;

it('adds the prefix for the type when it is missing', function () {
    expect(CacNumber::normalise('123456', CacType::Rc))->toBe('RC123456')
        ->and(CacNumber::normalise('2345678', CacType::Bn))->toBe('BN2345678')
        ->and(CacNumber::normalise('98765', CacType::It))->toBe('IT98765')
        ->and(CacNumber::normalise('RC123456', CacType::Rc))->toBe('RC123456');
});

it('removes spaces and upper-cases', function () {
    expect(CacNumber::normalise(' rc 123 456 ', CacType::Rc))->toBe('RC123456')
        ->and(CacNumber::normalise('bn 77', CacType::Bn))->toBe('BN77');
});

it('accepts the prefix then 1 to 8 digits', function (string $raw, CacType $type, bool $valid) {
    expect(CacNumber::valid($raw, $type))->toBe($valid);
})->with([
    ['RC123456', CacType::Rc, true],
    ['1', CacType::Rc, true],
    ['12345678', CacType::Bn, true],
    ['123456789', CacType::Rc, false],
    ['RC12A456', CacType::Rc, false],
    ['', CacType::Rc, false],
    ['BN123456', CacType::Rc, false],
    ['RC-123456', CacType::Rc, false],
]);
