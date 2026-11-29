<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Support\Security\Hasher;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Identity\Events\NewDeviceSignedIn;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Identity\Support\DeviceCookies;
use Modules\Identity\Support\DeviceLabel;

/**
 * Records the browser a member just signed in on with a code, and trusts it for
 * identity.member.trusted_days with a new token (ADR-026). A browser new to a
 * member who already has another device raises NewDeviceSignedIn.
 */
final class RegisterDevice
{
    public const string SESSION_KEY = 'identity.device';

    public const string DEVICE_PURPOSE = 'device';

    public const string TOKEN_PURPOSE = 'device_token';

    /**
     * @return array{0: Device, 1: string} the device and the plain token for its cookie
     */
    public function handle(User $member, Request $request): array
    {
        $deviceHash = Hasher::hash(DeviceCookies::device($request), self::DEVICE_PURPOSE);
        $token = DeviceCookies::newToken();
        $now = Carbon::now();
        $parsed = DeviceLabel::parse((string) $request->userAgent());

        $device = Device::query()->where('user_id', $member->id)->where('device_hash', $deviceHash)->first();
        $isNew = ! $device instanceof Device;
        $hasOthers = $isNew && Device::query()->where('user_id', $member->id)->exists();

        $device ??= new Device;
        $device->user_id = $member->id;
        $device->device_hash = $deviceHash;
        $device->token_hash = Hasher::hash($token, self::TOKEN_PURPOSE);
        $device->kind = $parsed['kind'];
        $device->label = $parsed['label'];
        $device->last_ip = $request->ip();
        $device->last_seen_at = $now;
        $device->trusted_until = $now->copy()->addDays(self::trustedDays());
        $device->signed_out_at = null;
        $device->save();

        $request->session()->put(self::SESSION_KEY, $device->id);

        if ($isNew && $hasOthers) {
            NewDeviceSignedIn::dispatch($member->id, $device->id);
        }

        return [$device, $token];
    }

    private static function trustedDays(): int
    {
        $days = setting('identity.member.trusted_days');

        return is_int($days) ? $days : 0;
    }
}
