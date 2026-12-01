<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Partners\Support\WorkingDays;

it('skips the weekend: Friday plus 2 is Tuesday at 17:00', function () {
    $due = WorkingDays::add(CarbonImmutable::parse('2027-01-08 10:00', 'Africa/Lagos'), 2);

    expect($due->timezone('Africa/Lagos')->format('D Y-m-d H:i'))->toBe('Tue 2027-01-12 17:00');
});

it('counts Saturday plus 1 as Monday', function () {
    $due = WorkingDays::add(CarbonImmutable::parse('2027-01-09 12:00', 'Africa/Lagos'), 1);

    expect($due->timezone('Africa/Lagos')->format('D Y-m-d H:i'))->toBe('Mon 2027-01-11 17:00');
});

it('works in Lagos time', function () {
    // 23:30 UTC on Friday is already Saturday 00:30 in Lagos.
    $due = WorkingDays::add(CarbonImmutable::parse('2027-01-08 23:30', 'UTC'), 1);

    expect($due->timezone('Africa/Lagos')->format('D Y-m-d H:i'))->toBe('Mon 2027-01-11 17:00')
        ->and($due->utc()->format('Y-m-d H:i'))->toBe('2027-01-11 16:00');
});
