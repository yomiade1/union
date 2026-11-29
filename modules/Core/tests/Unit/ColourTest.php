<?php

declare(strict_types=1);

use Modules\Core\Theme\Colour;

it('returns each end at weight 0 and 1', function () {
    expect(Colour::mix('#14213D', '#FFD21F', 0.0))->toBe('#14213D')
        ->and(Colour::mix('#14213D', '#FFD21F', 1.0))->toBe('#FFD21F');
});

it('mixes black and white into mid grey', function () {
    expect(Colour::mix('#000000', '#FFFFFF', 0.5))->toBe('#808080');
});

it('accepts six-digit hex only', function () {
    expect(Colour::isHex('#14213D'))->toBeTrue()
        ->and(Colour::isHex('#14213d'))->toBeTrue()
        ->and(Colour::isHex('14213D'))->toBeFalse()
        ->and(Colour::isHex('#FFF'))->toBeFalse()
        ->and(Colour::isHex('#GG0000'))->toBeFalse();
});

it('rejects a bad hex', function () {
    Colour::mix('navy', '#FFFFFF', 0.5);
})->throws(InvalidArgumentException::class);

it('rejects a weight outside 0 to 1', function () {
    Colour::mix('#000000', '#FFFFFF', 1.5);
})->throws(InvalidArgumentException::class);
