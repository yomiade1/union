<?php

declare(strict_types=1);

use App\Support\Security\Hasher;

test('same input gives the same hash', function () {
    $hash = Hasher::hash('08034127756', 'phone');

    expect($hash)->toBe(Hasher::hash('08034127756', 'phone'))
        ->and($hash)->toMatch('/^[0-9a-f]{64}$/');
});

test('different purpose gives a different hash', function () {
    expect(Hasher::hash('12345', 'staff_no'))->not->toBe(Hasher::hash('12345', 'ippis'));
});

test('normalises case and spaces', function () {
    expect(Hasher::hash(' AB 12 cd ', 'staff_no'))->toBe(Hasher::hash('ab12cd', 'staff_no'));
});

test('missing key throws', function () {
    config(['platform.hash_key' => null]);

    Hasher::hash('x', 'phone');
})->throws(RuntimeException::class);

test('short key throws', function () {
    config(['platform.hash_key' => 'base64:'.base64_encode('too-short')]);

    Hasher::assertKey();
})->throws(RuntimeException::class);
