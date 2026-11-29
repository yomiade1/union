<?php

declare(strict_types=1);

namespace Modules\Identity\Policies;

use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;

/**
 * A member manages only their own devices.
 */
final class DevicePolicy
{
    public function signOut(User $user, Device $device): bool
    {
        return $device->user_id === $user->id && ! $device->isSignedOut();
    }
}
