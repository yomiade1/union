<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Support\Security\Hasher;
use Illuminate\Auth\AuthManager;
use Illuminate\Http\Request;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Identity\Support\DeviceCookies;

/**
 * Signs a member back in on a trusted device: a new session with both device
 * cookies, a matching token, trust not expired, the device not signed out and
 * the account an active member (ADR-026). Anything else returns null and
 * forgets the token cookie.
 */
final readonly class ResumeTrustedDevice
{
    public const string RESUMED = 'identity.resumed';

    public function __construct(private AuthManager $auth) {}

    public function handle(Request $request): ?User
    {
        $guard = $this->auth->guard('web');
        if ($guard->check()) {
            return null;
        }

        $token = DeviceCookies::token($request);
        $device = DeviceCookies::existingDevice($request);
        if ($token === null || $device === null) {
            if ($request->cookies->has(DeviceCookies::TOKEN)) {
                DeviceCookies::forgetToken();
            }

            return null;
        }

        $row = $this->find($device, $token);
        $user = $row?->user;
        if (! $row instanceof Device || ! $user instanceof User || $user->type !== UserType::Member || $user->status !== UserStatus::Active) {
            DeviceCookies::forgetToken();

            return null;
        }

        $guard->login($user);
        $request->session()->regenerate();
        $request->session()->put(RegisterDevice::SESSION_KEY, $row->id);
        $request->session()->put(self::RESUMED, true);

        return $user;
    }

    /** The trusted, signed-in device row whose token matches, or null. */
    private function find(string $device, string $token): ?Device
    {
        $tokenHash = Hasher::hash($token, RegisterDevice::TOKEN_PURPOSE);

        $rows = Device::query()
            ->with('user')
            ->where('device_hash', Hasher::hash($device, RegisterDevice::DEVICE_PURPOSE))
            ->whereNotNull('token_hash')
            ->whereNull('signed_out_at')
            ->where('trusted_until', '>', now())
            ->get();

        return $rows->first(fn (Device $row): bool => hash_equals((string) $row->token_hash, $tokenHash));
    }
}
