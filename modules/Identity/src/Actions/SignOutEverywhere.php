<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;

/**
 * Signs a member out on every device except the one in use, and rotates the
 * remember token. Returns how many devices were signed out.
 */
final class SignOutEverywhere
{
    private const int REMEMBER_LENGTH = 60;

    public function handle(User $member, Device $current): int
    {
        $count = Device::query()
            ->where('user_id', $member->id)
            ->whereKeyNot($current->id)
            ->whereNull('signed_out_at')
            ->update(['signed_out_at' => Carbon::now(), 'token_hash' => null, 'updated_at' => Carbon::now()]);

        $member->setRememberToken(Str::random(self::REMEMBER_LENGTH));
        $member->save();

        return $count;
    }
}
