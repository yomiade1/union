<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\AddHolidayHours;
use Modules\Partners\Actions\RemoveHolidayHours;
use Modules\Partners\Actions\SaveLocation;
use Modules\Partners\Data\LocationData;
use Modules\Partners\Locations\HolidayHours;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Panels\Partner\Resources\LocationResource;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\EditLocation;
use Modules\Partners\Support\PartnerRoles;

/**
 * @return array{0: Modules\Identity\Models\User, 1: PartnerLocation}
 */
function holidayShop(): array
{
    $partner = test()->partner();
    $user = test()->partnerUser($partner);
    $location = app(SaveLocation::class)->handle($user, $partner, null, new LocationData(
        name: 'Adebayo Stores Ikeja',
        address: '12 Allen Avenue, Ikeja',
        state: 'LA',
        hours: ['mon' => [['08:00', '20:00']]],
    ));

    return [$user, $location];
}

function inDays(int $days): string
{
    return CarbonImmutable::now('Africa/Lagos')->addDays($days)->toDateString();
}

function holidayError(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }
    test()->fail('Expected a refusal.');
}

it('adds and removes holiday hours, audited', function () {
    [$user, $location] = holidayShop();

    app(AddHolidayHours::class)->handle($user, $location, inDays(20), true);
    app(AddHolidayHours::class)->handle($user, $location, inDays(10), false, '10:00', '13:00');

    expect($location->refresh()->holiday_hours)->toEqual([
        ['date' => inDays(10), 'closed' => false, 'open' => '10:00', 'close' => '13:00'],
        ['date' => inDays(20), 'closed' => true],
    ]);
    $entry = AuditEntry::query()->where('action', 'partners.location.holiday_saved')->latest('id')->first();
    expect($entry->meta)->toEqual(['partner' => $location->partner->ulid, 'location' => $location->ulid, 'value' => inDays(10), 'type' => 'hours']);

    app(RemoveHolidayHours::class)->handle($user, $location, inDays(20));
    expect($location->refresh()->holiday_hours)->toEqual([['date' => inDays(10), 'closed' => false, 'open' => '10:00', 'close' => '13:00']])
        ->and(AuditEntry::query()->where('action', 'partners.location.holiday_saved')->count())->toBe(3);
});

it('keeps one entry per date', function () {
    [$user, $location] = holidayShop();
    app(AddHolidayHours::class)->handle($user, $location, inDays(5), true);

    expect(holidayError(fn () => app(AddHolidayHours::class)->handle($user, $location, inDays(5), false, '09:00', '12:00')))
        ->toBe(['date' => ['You already have holiday hours on this date. Remove them first.']]);
});

it('takes dates from today to a year ahead, with closing after opening', function () {
    [$user, $location] = holidayShop();

    expect(holidayError(fn () => app(AddHolidayHours::class)->handle($user, $location, inDays(-1), true)))->toHaveKey('date')
        ->and(holidayError(fn () => app(AddHolidayHours::class)->handle($user, $location, inDays(370), true)))->toHaveKey('date')
        ->and(holidayError(fn () => app(AddHolidayHours::class)->handle($user, $location, 'next friday', true)))->toHaveKey('date')
        ->and(holidayError(fn () => app(AddHolidayHours::class)->handle($user, $location, inDays(3), false, '14:00', '10:00')))->toHaveKey('close')
        ->and(holidayError(fn () => app(AddHolidayHours::class)->handle($user, $location, inDays(3), false)))->toHaveKey('open');

    expect(app(AddHolidayHours::class)->handle($user, $location, inDays(0), true)->holiday_hours)->toHaveCount(1);
});

it('holds at most 60 entries', function () {
    [$user, $location] = holidayShop();
    $entries = array_map(fn (int $i): array => ['date' => inDays($i), 'closed' => true], range(1, HolidayHours::MAX));
    $location->forceFill(['holiday_hours' => $entries])->save();

    expect(holidayError(fn () => app(AddHolidayHours::class)->handle($user, $location->refresh(), inDays(100), true)))
        ->toBe(['date' => ['You can add up to 60 holiday dates. Remove one to add another.']]);
});

it('adds and removes holiday hours on the edit page, and refuses a Cashier', function () {
    [, $location] = holidayShop();
    $this->asPartnerUser($location->partner);

    $this->get(LocationResource::getUrl('edit', ['record' => $location]))->assertOk()->assertSee('Holiday hours');

    Livewire::test(EditLocation::class, ['record' => $location->ulid])
        ->callAction('addHoliday', ['date' => inDays(7), 'closed' => false, 'open' => '10:00', 'close' => '14:00'])
        ->assertHasNoActionErrors()
        ->assertSee('10am to 2pm');
    expect($location->refresh()->holiday_hours)->toHaveCount(1);

    Livewire::test(EditLocation::class, ['record' => $location->ulid])
        ->call('removeHoliday', inDays(7));
    expect($location->refresh()->holiday_hours)->toEqual([]);

    $cashier = $this->partnerUser($location->partner, PartnerRoles::CASHIER);
    expect(fn () => app(AddHolidayHours::class)->handle($cashier, $location, inDays(7), true))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class)
        ->and(fn () => app(RemoveHolidayHours::class)->handle($cashier, $location, inDays(7)))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});
