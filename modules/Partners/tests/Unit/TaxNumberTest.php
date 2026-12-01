<?php

declare(strict_types=1);

use Modules\Partners\Support\TaxNumber;

it('keeps only the digits', function () {
    expect(TaxNumber::normalise('12345678-0001'))->toBe('123456780001')
        ->and(TaxNumber::normalise(' 1234 5678 '))->toBe('12345678');
});

it('accepts 8 to 14 digits', function (string $value, bool $valid) {
    expect(TaxNumber::valid($value))->toBe($valid);
})->with([
    ['12345678', true],
    ['12345678-0001', true],
    ['12345678901234', true],
    ['1234567', false],
    ['123456789012345', false],
    ['', false],
    ['TIN-ABC', false],
]);

it('masks all but the first 4 and last 2 digits', function () {
    expect(TaxNumber::mask('12345678'))->toBe('1234•••78')
        ->and(TaxNumber::mask('12345678-0001'))->toBe('1234•••01');
});

it('hashes the normal form the same way every time', function () {
    expect(TaxNumber::hash('12345678-0001'))->toBe(TaxNumber::hash('123456780001'))
        ->and(TaxNumber::hash('12345678'))->toHaveLength(64)
        ->and(TaxNumber::hash('12345678'))->not->toBe(TaxNumber::hash('12345679'));
});
