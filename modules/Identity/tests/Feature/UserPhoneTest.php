<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Modules\Identity\Models\User;

it('fills both phone columns with setPhone', function () {
    $user = User::factory()->create();

    $user->setPhone(PhoneNumber::parse('0803 412 7756'));
    $user->save();

    $fresh = $user->fresh();
    expect($fresh?->phone_e164)->toBe('+2348034127756')
        ->and($fresh?->phone_hash)->toBe(PhoneNumber::parse('+2348034127756')->hash())
        ->and($fresh?->phone()?->national())->toBe('0803 412 7756')
        ->and($fresh?->routeNotificationForSms())->toBe('+2348034127756');
});

it('keeps the phone columns out of mass assignment', function () {
    expect((new User)->isFillable('phone_e164'))->toBeFalse()
        ->and((new User)->isFillable('phone_hash'))->toBeFalse();
});

it('finds a user by phone hash with wherePhone', function () {
    $user = User::factory()->create();
    $user->setPhone(PhoneNumber::parse('08034127756'));
    $user->save();
    User::factory()->create();

    $found = User::query()->wherePhone(PhoneNumber::parse('+234 803 412 7756'))->get();

    expect($found)->toHaveCount(1)
        ->and($found->first()?->is($user))->toBeTrue()
        ->and(User::query()->wherePhone(PhoneNumber::parse('08034127757'))->exists())->toBeFalse();
});

it('has no phone when none is set', function () {
    $user = User::factory()->create();

    expect($user->phone())->toBeNull()
        ->and($user->routeNotificationForSms())->toBeNull();
});

it('shows a number with phone_display', function () {
    expect(phone_display('+2348034127756'))->toBe('0803 412 7756')
        ->and(phone_display(null))->toBe('')
        ->and(phone_display('+447400123456'))->toBe('+44 7400 123456');
});
