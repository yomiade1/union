<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;

/**
 * Signs one of a member's devices out. That browser is signed out on its next
 * request (TrackMemberDevice) and cannot resume, because its token is gone.
 */
final class SignOutDevice
{
    public function handle(User $member, Device $device): void
    {
        Gate::forUser($member)->authorize('signOut', $device);

        $device->signed_out_at = Carbon::now();
        $device->token_hash = null;
        $device->save();
    }
}
