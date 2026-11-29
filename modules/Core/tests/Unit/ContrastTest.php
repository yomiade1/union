<?php

declare(strict_types=1);

use Modules\Core\Theme\Contrast;

it('gives 21 for black on white', function () {
    expect(round(Contrast::ratio('#000000', '#FFFFFF'), 2))->toBe(21.0)
        ->and(round(Contrast::ratio('#FFFFFF', '#000000'), 2))->toBe(21.0);
});

it('passes navy on white', function () {
    expect(Contrast::ratio('#14213D', '#FFFFFF'))->toBeGreaterThanOrEqual(4.5);
});

it('fails yellow on white', function () {
    expect(Contrast::ratio('#FFD21F', '#FFFFFF'))->toBeLessThan(4.5);
});

it('passes navy on yellow', function () {
    expect(Contrast::ratio('#14213D', '#FFD21F'))->toBeGreaterThanOrEqual(4.5);
});

it('picks ink for yellow and white for navy', function () {
    expect(Contrast::best('#FFD21F', ['#FFFFFF', '#14213D']))->toBe('#14213D')
        ->and(Contrast::best('#14213D', ['#FFFFFF', '#14213D']))->toBe('#FFFFFF');
});
