<?php

declare(strict_types=1);

use App\Support\Phone\InvalidPhoneNumber;
use App\Support\Phone\PhoneNumber;
use App\Support\Security\Hasher;

it('gives the same E.164 for each input form', function (string $input) {
    expect(PhoneNumber::parse($input)->e164())->toBe('+2348034127756');
})->with([
    '0803 412 7756',
    '08034127756',
    '8034127756',
    '+2348034127756',
    '2348034127756',
    '+234 (0) 803 412 7756',
    '0803-412-7756',
]);

it('formats national and international', function () {
    $phone = PhoneNumber::parse('08034127756');

    expect($phone->national())->toBe('0803 412 7756')
        ->and($phone->international())->toBe('+234 803 412 7756')
        ->and($phone->region())->toBe('NG')
        ->and($phone->isMobile())->toBeTrue();
});

it('masks as 0803****756', function () {
    expect(PhoneNumber::parse('+2348034127756')->masked())->toBe('0803****756');
});

it('knows a Lagos landline is not mobile', function () {
    $landline = PhoneNumber::parse('0201 234 5678');

    expect($landline->isMobile())->toBeFalse()
        ->and($landline->region())->toBe('NG');
});

it('throws for numbers that are not valid', function (string $input) {
    PhoneNumber::parse($input);
})->throws(InvalidPhoneNumber::class)->with(['0803', 'abc', '+2340000000', '']);

it('returns null from tryParse for rubbish', function () {
    expect(PhoneNumber::tryParse('abc'))->toBeNull()
        ->and(PhoneNumber::tryParse('0803 412 7756')?->e164())->toBe('+2348034127756');
});

it('reads a UK number with region GB', function () {
    $phone = PhoneNumber::parse('+447400123456');

    expect($phone->region())->toBe('GB')
        ->and($phone->isMobile())->toBeTrue()
        ->and(PhoneNumber::fromE164('+447400123456')->equals($phone))->toBeTrue();
});

it('hashes the E.164 form with the phone purpose', function () {
    $phone = PhoneNumber::parse('0803 412 7756');

    expect($phone->hash())->toBe(Hasher::hash('+2348034127756', 'phone'))
        ->and($phone->hash())->toBe(Hasher::hash('+2348034127756', PhoneNumber::HASH_PURPOSE))
        ->and($phone->hash())->not->toBe(Hasher::hash('+2348034127756', 'email'));
});

it('compares with equals', function () {
    expect(PhoneNumber::parse('0803 412 7756')->equals(PhoneNumber::parse('+2348034127756')))->toBeTrue()
        ->and(PhoneNumber::parse('0803 412 7756')->equals(PhoneNumber::parse('0803 412 7757')))->toBeFalse();
});

it('only takes E.164 in fromE164', function () {
    PhoneNumber::fromE164('08034127756');
})->throws(InvalidPhoneNumber::class);
