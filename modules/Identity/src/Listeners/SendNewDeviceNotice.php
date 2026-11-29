<?php

declare(strict_types=1);

namespace Modules\Identity\Listeners;

use Modules\Identity\Events\NewDeviceSignedIn;
use Modules\Identity\Models\Device;
use Modules\Identity\Notifications\NewDeviceNotice;

/**
 * Sends the new-device notice by text message and to the member's inbox.
 */
final class SendNewDeviceNotice
{
    public function handle(NewDeviceSignedIn $event): void
    {
        $device = Device::query()->with('user')->whereKey($event->deviceId)->where('user_id', $event->userId)->first();
        if ($device === null || $device->user === null) {
            return;
        }

        $device->user->notify(NewDeviceNotice::for($device));
    }
}
