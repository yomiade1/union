<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Auth\AuthManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\Device;
use Modules\Identity\Support\DeviceCookies;

/**
 * "Sign out" on this device: the device row is signed out, the session ends and
 * the token cookie is forgotten. The `device` cookie stays, so this browser is
 * recognised next time and gets no new-device notice.
 */
final readonly class SignOutMember
{
    public function __construct(private AuthManager $auth) {}

    public function handle(Request $request): void
    {
        $deviceId = $request->session()->get(RegisterDevice::SESSION_KEY);
        $userId = $this->auth->guard('web')->id();
        if (is_int($deviceId) && $userId !== null) {
            Device::query()->whereKey($deviceId)->where('user_id', $userId)
                ->update(['signed_out_at' => Carbon::now(), 'token_hash' => null, 'updated_at' => Carbon::now()]);
        }

        $this->auth->guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        DeviceCookies::forgetToken();
    }
}
