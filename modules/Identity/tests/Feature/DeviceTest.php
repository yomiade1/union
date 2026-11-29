<?php

declare(strict_types=1);

use App\Support\Security\Hasher;
use Illuminate\Support\Facades\Event;
use Modules\Identity\Enums\DeviceKind;
use Modules\Identity\Events\NewDeviceSignedIn;
use Modules\Identity\Models\Device;
use Tests\Concerns\SignsInOnDevices;

uses(SignsInOnDevices::class);

it('creates one device on sign-in and stores only hashes of the cookie values', function () {
    $cookies = $this->signInOnDevice();

    $device = Device::query()->sole();
    expect(strlen($cookies['device']))->toBe(40)
        ->and(strlen($cookies['device_token']))->toBe(64)
        ->and($device->device_hash)->toBe(Hasher::hash($cookies['device'], 'device'))
        ->and($device->token_hash)->toBe(Hasher::hash($cookies['device_token'], 'device_token'))
        ->and($device->kind)->toBe(DeviceKind::Android)
        ->and($device->label)->toBe('TECNO KI5k')
        ->and($device->last_ip)->toBe('127.0.0.1')
        ->and($device->signed_out_at)->toBeNull()
        ->and($device->trusted_until->isAfter(now()->addDays(89)))->toBeTrue()
        ->and(session('identity.device'))->toBe($device->id)
        ->and(json_encode(Device::query()->sole()->getAttributes()))->not->toContain($cookies['device'])
        ->not->toContain($cookies['device_token']);
});

it('reuses the row when the same browser signs in again', function () {
    $first = $this->signInOnDevice();
    $second = $this->signInOnDevice(cookies: ['device' => $first['device']]);

    expect(Device::query()->count())->toBe(1)
        ->and($second['device'])->toBe($first['device'])
        ->and($second['device_token'])->not->toBe($first['device_token'])
        ->and(Device::query()->sole()->token_hash)->toBe(Hasher::hash($second['device_token'], 'device_token'));
});

it('sends no notice for the first device', function () {
    Event::fake([NewDeviceSignedIn::class]);

    $this->signInOnDevice();

    Event::assertNotDispatched(NewDeviceSignedIn::class);
});

it('dispatches NewDeviceSignedIn for a second device', function () {
    Event::fake([NewDeviceSignedIn::class]);

    $this->signInOnDevice();
    $this->signInOnDevice(self::SAMSUNG_UA);

    $second = Device::query()->latest('id')->first();
    Event::assertDispatched(NewDeviceSignedIn::class, fn (NewDeviceSignedIn $event): bool => $event->deviceId === $second->id && $event->userId === $second->user_id);
    Event::assertDispatchedTimes(NewDeviceSignedIn::class, 1);
});
