<?php

declare(strict_types=1);

use Modules\Members\Support\CardQr;

it('makes an SVG with a role and a label, no prolog, no style and no script', function () {
    $svg = (string) CardQr::svg('K7QM2XPA9DRT4WNC');

    expect($svg)->toStartWith('<svg')
        ->toContain('role="img"')
        ->toContain('aria-label="Member QR code"')
        ->toContain('class="qr"')
        ->not->toContain('<?xml')
        ->not->toContain('style=')
        ->not->toContain('<script');
});

it('gives the same SVG for the same card number and another for another number', function () {
    expect((string) CardQr::svg('K7QM2XPA9DRT4WNC'))->toBe((string) CardQr::svg('K7QM2XPA9DRT4WNC'))
        ->and((string) CardQr::svg('K7QM2XPA9DRT4WNC'))->not->toBe((string) CardQr::svg('B3HT6YVE8LQZ2MKP'));
});

it('holds nothing readable: no name, member ID or card number as text', function () {
    $svg = (string) CardQr::svg('K7QM2XPA9DRT4WNC');

    expect($svg)->not->toContain('K7QM2XPA9DRT4WNC')
        ->not->toContain('Amina')
        ->not->toContain('XX-LA-000042');
});
