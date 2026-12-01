<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Partners\Locations\HolidayHours;
use Modules\Partners\Locations\OpeningHours;

function openingWeekdays(): OpeningHours
{
    return OpeningHours::fromArray([
        'mon' => [['08:00', '20:00']],
        'tue' => [['08:00', '20:00']],
        'wed' => [['08:00', '20:00']],
        'thu' => [['08:00', '20:00']],
        'fri' => [['08:00', '20:00']],
        'sat' => [['09:00', '14:00']],
        'sun' => [],
    ]);
}

it('reads from and writes to an array, with missing days closed', function () {
    $hours = OpeningHours::fromArray(['mon' => [['08:00', '20:00']], 'sat' => [['09:30', '14:00']]]);

    expect($hours->toArray())->toBe([
        'mon' => [['08:00', '20:00']],
        'tue' => [],
        'wed' => [],
        'thu' => [],
        'fri' => [],
        'sat' => [['09:30', '14:00']],
        'sun' => [],
    ])
        ->and(OpeningHours::fromArray($hours->toArray())->toArray())->toBe($hours->toArray())
        ->and($hours->hasOpenDay())->toBeTrue()
        ->and(OpeningHours::fromArray([])->hasOpenDay())->toBeFalse();
});

it('refuses a closing time before or at the opening time', function (array $span) {
    expect(fn () => OpeningHours::fromArray(['mon' => [$span]]))->toThrow(InvalidArgumentException::class);
})->with([
    'before' => [['20:00', '08:00']],
    'same' => [['08:00', '08:00']],
    'not a time' => [['8am', '20:00']],
    'past midnight' => [['22:00', '24:30']],
]);

it('refuses two spans in one day and unknown days', function () {
    expect(fn () => OpeningHours::fromArray(['mon' => [['08:00', '12:00'], ['14:00', '18:00']]]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => OpeningHours::fromArray(['monday' => [['08:00', '12:00']]]))->toThrow(InvalidArgumentException::class);
});

it('is open inside the hours in Lagos time, and a holiday wins over the week', function () {
    $hours = openingWeekdays();
    // Monday 4 Jan 2027, 9am in Lagos is 8am UTC.
    $mondayNine = CarbonImmutable::parse('2027-01-04 08:00', 'UTC');

    expect($hours->isOpenAt($mondayNine))->toBeTrue()
        ->and($hours->isOpenAt(CarbonImmutable::parse('2027-01-04 19:30', 'UTC')))->toBeFalse() // 8:30pm Lagos
        ->and($hours->isOpenAt(CarbonImmutable::parse('2027-01-10 10:00', 'Africa/Lagos')))->toBeFalse(); // Sunday

    $holidays = HolidayHours::fromArray([
        ['date' => '2027-01-04', 'closed' => true],
        ['date' => '2027-01-05', 'closed' => false, 'open' => '10:00', 'close' => '13:00'],
    ]);

    expect($hours->isOpenAt($mondayNine, $holidays))->toBeFalse()
        ->and($hours->isOpenAt(CarbonImmutable::parse('2027-01-05 09:00', 'Africa/Lagos'), $holidays))->toBeFalse()
        ->and($hours->isOpenAt(CarbonImmutable::parse('2027-01-05 12:00', 'Africa/Lagos'), $holidays))->toBeTrue()
        ->and($hours->isOpenAt(CarbonImmutable::parse('2027-01-06 09:00', 'Africa/Lagos'), $holidays))->toBeTrue()
        ->and($holidays->forDate('2027-01-05'))->toBe(['date' => '2027-01-05', 'closed' => false, 'open' => '10:00', 'close' => '13:00'])
        ->and($holidays->forDate('2027-01-07'))->toBeNull();
});

it('writes a summary that groups days with the same hours', function () {
    expect(openingWeekdays()->summary())->toBe('Mon–Fri 8am to 8pm · Sat 9am to 2pm · Sun closed')
        ->and(OpeningHours::fromArray(['mon' => [['08:30', '12:00']], 'wed' => [['08:30', '12:00']]])->summary())
        ->toBe('Mon 8:30am to 12pm · Tue closed · Wed 8:30am to 12pm · Thu–Sun closed')
        ->and(OpeningHours::fromArray([])->summary())->toBe('Mon–Sun closed');
});
