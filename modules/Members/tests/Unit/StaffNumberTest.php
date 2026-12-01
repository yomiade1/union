<?php

declare(strict_types=1);

use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;

function staffUnion(int $id): Organisation
{
    return (new Organisation)->forceFill(['id' => $id]);
}

it('removes spaces, dashes, slashes, dots and underscores and upper-cases', function (string $raw, string $normal) {
    expect(StaffNumber::normalise($raw))->toBe($normal);
})->with([
    ['psn-00123', 'PSN00123'],
    ['ab/12.34_5', 'AB12345'],
    [' 48 1 - 21 ', '48121'],
    ["\t0012 345\n", '12345'],
]);

it('removes leading zeros only when every character is a digit', function () {
    expect(StaffNumber::normalise('0012 345'))->toBe('12345')
        ->and(StaffNumber::normalise('00-0'))->toBe('0')
        ->and(StaffNumber::normalise('PSN-00123'))->toBe('PSN00123')
        ->and(StaffNumber::normalise('0A12'))->toBe('0A12');
});

it('masks all but the first two and last two characters', function () {
    expect(StaffNumber::mask('480021'))->toBe('48•••21')
        ->and(StaffNumber::mask('48 00-21'))->toBe('48•••21')
        ->and(StaffNumber::mask('PSN00123'))->toBe('PS•••23')
        ->and(StaffNumber::mask('12345'))->toBe('12•••45')
        ->and(StaffNumber::mask('1234'))->toBe('••••')
        ->and(StaffNumber::mask('12'))->toBe('••');
});

it('hashes per union: stable within one, different between two', function () {
    $a = StaffNumber::hash('0048 0021', staffUnion(1));

    expect($a)->toHaveLength(64)
        ->and(StaffNumber::hash('480021', staffUnion(1)))->toBe($a)
        ->and(StaffNumber::hash('48-00-21', staffUnion(1)))->toBe($a)
        ->and(StaffNumber::hash('480021', staffUnion(2)))->not->toBe($a)
        ->and($a)->not->toContain('480021');
});
