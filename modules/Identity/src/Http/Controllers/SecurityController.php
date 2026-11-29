<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Actions\SignOutDevice;
use Modules\Identity\Actions\SignOutEverywhere;
use Modules\Identity\Http\Middleware\RequireAppPin;
use Modules\Identity\Http\Middleware\TrackMemberDevice;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;

/**
 * Me → Security and devices (prototype SCREENS.security, MEM-11): where the
 * member is signed in, sign out one device or every other device, and the
 * App PIN row (S2.07).
 */
final class SecurityController
{
    public const string HELP_KEY = 'identity.security.devices';

    public function show(Request $request): View
    {
        $current = self::current($request);

        $others = Device::query()
            ->where('user_id', $current->user_id)
            ->whereKeyNot($current->id)
            ->whereNull('signed_out_at')
            ->orderByDesc('last_seen_at')
            ->get();

        return view('identity::security.devices', [
            'current' => $current,
            'others' => $others,
            'pinEnabled' => RequireAppPin::enabled(),
            'pinOn' => self::member($request)->getAttribute('app_pin_hash') !== null,
        ]);
    }

    public function signOutDevice(Request $request, Device $device, SignOutDevice $signOut): RedirectResponse
    {
        $signOut->handle(self::member($request), $device);

        return redirect()->route('identity.security')
            ->with('toast', __('identity.devices.signed_out_one', ['device' => $device->displayName()]));
    }

    public function signOutEverywhere(Request $request, SignOutEverywhere $signOut): RedirectResponse
    {
        $signOut->handle(self::member($request), self::current($request));

        return redirect()->route('identity.security')->with('toast', __('identity.devices.signed_out_others'));
    }

    /** The device set by TrackMemberDevice. */
    private static function current(Request $request): Device
    {
        $device = $request->attributes->get(TrackMemberDevice::ATTRIBUTE);
        abort_unless($device instanceof Device, 403);

        return $device;
    }

    private static function member(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
