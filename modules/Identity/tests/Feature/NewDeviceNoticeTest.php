<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\NewDeviceNotice;
use Tests\Concerns\SignsInOnDevices;

uses(SignsInOnDevices::class);

it('texts the member with the device name and no link', function () {
    $this->signInOnDevice();
    $this->signInOnDevice(self::SAMSUNG_UA);

    $sent = $this->fakeSms()->sent();
    $notice = end($sent);
    expect($notice->to)->toBe('+2348034127756')
        ->and($notice->text)->toContain('new sign-in on SM-A055F at ')
        ->toContain('Sign out everywhere')
        ->not->toContain('http')
        ->not->toContain('www.')
        ->and(mb_strlen(str_replace(brand('name'), 'Lagos Unions', $notice->text)))->toBeLessThan(160);
});

it('keeps the notice as a database notification with the device only', function () {
    $this->signInOnDevice();
    $this->signInOnDevice(self::SAMSUNG_UA);

    $member = User::query()->sole();
    $device = Device::query()->latest('id')->first();
    $stored = $member->notifications()->sole();
    expect($stored->type)->toBe(NewDeviceNotice::class)
        ->and($stored->data)->toEqual(['device' => $device->ulid, 'label' => 'SM-A055F']);
});

it('is queued on the messages queue', function () {
    Notification::fake();

    $this->signInOnDevice();
    $this->signInOnDevice(self::SAMSUNG_UA);

    Notification::assertSentTo(User::query()->sole(), NewDeviceNotice::class, fn (NewDeviceNotice $notice): bool => $notice->queue === 'messages');
    Notification::assertCount(1);
});
