<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Identity\Actions\RegisterDevice;
use Modules\Identity\Models\Device;
use Symfony\Component\HttpFoundation\Response;

/**
 * Member app routes (alias `member.device`, after `member`): the session's
 * device must exist, belong to the member and not be signed out, or the member
 * is signed out here. Last seen time and address are updated every few minutes.
 * The device is shared with the controller as the request attribute
 * `identity.device`.
 */
final readonly class TrackMemberDevice
{
    public const string ATTRIBUTE = 'identity.device';

    public function __construct(private AuthManager $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $userId = $this->auth->guard('web')->id();
        $deviceId = $request->session()->get(RegisterDevice::SESSION_KEY);
        $device = is_int($deviceId) ? Device::query()->find($deviceId) : null;

        if (! $device instanceof Device || $device->isSignedOut() || $device->user_id !== $userId) {
            $this->auth->guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('identity.sign_in')->with('toast', __('identity.devices.signed_out_here'));
        }

        $now = Carbon::now();
        if ($device->last_seen_at->lt($now->copy()->subMinutes(self::seenEveryMinutes()))) {
            $device->last_seen_at = $now;
            $device->last_ip = $request->ip();
            $device->save();
        }

        $request->attributes->set(self::ATTRIBUTE, $device);

        return $next($request);
    }

    private static function seenEveryMinutes(): int
    {
        $minutes = setting('identity.device.seen_every_minutes');

        return is_int($minutes) ? $minutes : 0;
    }
}
