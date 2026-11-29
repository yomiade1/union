<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Identity\Models\User;
use Modules\Members\Savings\NoSavingsYet;
use Modules\Members\Savings\SavingsMonth;

afterEach(function () {
    CarbonImmutable::setTestNow();
});

it('gives zero this month and since joining', function () {
    $summary = (new NoSavingsYet)->summary(new User);

    expect($summary->thisMonth->kobo)->toBe(0)
        ->and($summary->sinceJoining->kobo)->toBe(0)
        ->and(array_map(fn (SavingsMonth $month): int => $month->saved->kobo, $summary->months))->toBe([0, 0, 0, 0, 0, 0]);
});

it('gives the last six months up to this one across a year boundary', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-14 12:00:00', 'Africa/Lagos'));

    $labels = array_map(fn (SavingsMonth $month): string => $month->label, (new NoSavingsYet)->summary(new User)->months);

    expect($labels)->toBe(['Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb']);
});

it('uses Lagos time for this month', function () {
    // 23:30 UTC on 31 Dec is already 1 Jan in Lagos.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-31 23:30:00', 'UTC'));

    $labels = array_map(fn (SavingsMonth $month): string => $month->label, (new NoSavingsYet)->summary(new User)->months);

    expect(end($labels))->toBe('Jan')->and($labels[0])->toBe('Aug');
});
