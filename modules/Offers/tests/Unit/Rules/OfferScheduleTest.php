<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Offers\Exceptions\InvalidOffer;
use Modules\Offers\Rules\OfferSchedule;
use Modules\Partners\Models\PartnerLocation;

function scheduleShop(array $holidays = []): PartnerLocation
{
    $shop = new PartnerLocation;
    $shop->forceFill([
        'hours' => ['mon' => [['08:00', '20:00']], 'tue' => [['08:00', '20:00']], 'sat' => [['09:00', '14:00']]],
        'holiday_hours' => $holidays,
    ]);

    return $shop;
}

function lagos(string $at): CarbonImmutable
{
    return CarbonImmutable::parse($at, 'Africa/Lagos');
}

it('follows the deal days and hours in Lagos time', function () {
    $schedule = OfferSchedule::fromArray(['mon' => [['10:00', '12:00']]]);

    // Monday 11 January 2027.
    expect($schedule->allows(lagos('2027-01-11 10:30'), scheduleShop()))->toBeTrue()
        ->and($schedule->allows(lagos('2027-01-11 12:00'), scheduleShop()))->toBeFalse()
        ->and($schedule->allows(lagos('2027-01-12 10:30'), scheduleShop()))->toBeFalse()
        // 09:30 UTC is 10:30 in Lagos.
        ->and($schedule->allows(CarbonImmutable::parse('2027-01-11 09:30', 'UTC'), scheduleShop()))->toBeTrue()
        // Online deals follow the schedule only.
        ->and($schedule->allows(lagos('2027-01-11 11:00')))->toBeTrue();
});

it('runs whenever the shop is open when empty', function () {
    $schedule = OfferSchedule::fromArray([]);

    expect($schedule->isEmpty())->toBeTrue()
        ->and($schedule->allows(lagos('2027-01-16 10:00'), scheduleShop()))->toBeTrue()
        ->and($schedule->allows(lagos('2027-01-16 15:00'), scheduleShop()))->toBeFalse()
        ->and($schedule->allows(lagos('2027-01-17 10:00'), scheduleShop()))->toBeFalse();
});

it('lets a holiday entry of the shop win', function () {
    $schedule = OfferSchedule::fromArray([]);
    $shop = scheduleShop([['date' => '2027-01-11', 'closed' => true]]);

    expect($schedule->allows(lagos('2027-01-11 10:00'), $shop))->toBeFalse()
        ->and($schedule->allows(lagos('2027-01-12 10:00'), $shop))->toBeTrue();
});

it('refuses hours it cannot read', function () {
    expect(fn () => OfferSchedule::fromArray(['mon' => [['12:00', '10:00']]]))->toThrow(InvalidOffer::class)
        ->and(fn () => OfferSchedule::fromArray(['funday' => []]))->toThrow(InvalidOffer::class);
});
