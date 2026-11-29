<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Identity\Actions\RemoveAppPin;
use Modules\Identity\Actions\SetAppPin;
use Modules\Identity\Exceptions\AppPinLocked;
use Modules\Identity\Http\Middleware\RequireAppPin;
use Modules\Identity\Models\User;

/**
 * Me → Security and devices → App PIN (MEM-11): turn it on, change it or turn
 * it off. Uses the "Enter the code" screen's layout; there is no prototype screen.
 */
final class AppPinController
{
    public const string HELP_KEY = 'identity.security.pin';

    public function edit(Request $request): View
    {
        return view('identity::security.pin', ['hasPin' => self::member($request)->getAttribute('app_pin_hash') !== null]);
    }

    public function update(Request $request, SetAppPin $set): RedirectResponse
    {
        $member = self::member($request);

        try {
            $set->handle($member, self::input($request, 'pin'), self::input($request, 'confirm'), self::input($request, 'current'));
        } catch (AppPinLocked $locked) {
            throw ValidationException::withMessages(['current' => self::locked($locked)]);
        }

        return redirect()->route('identity.security')->with('toast', __('identity.pin.saved'));
    }

    public function destroy(Request $request, RemoveAppPin $remove): RedirectResponse
    {
        $member = self::member($request);

        try {
            $remove->handle($member, self::input($request, 'off_current'));
        } catch (AppPinLocked $locked) {
            throw ValidationException::withMessages(['off_current' => self::locked($locked)]);
        } catch (ValidationException $invalid) {
            // The turn-off form has its own field, so the message shows next to it.
            throw ValidationException::withMessages(['off_current' => $invalid->errors()['current'] ?? []]);
        }

        return redirect()->route('identity.security')->with('toast', __('identity.pin.removed'));
    }

    public static function locked(AppPinLocked $locked): string
    {
        return trans_choice('core.errors.too_many_tries', $locked->minutes(), ['count' => $locked->minutes()]);
    }

    private static function input(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : '';
    }

    private static function member(Request $request): User
    {
        abort_unless(RequireAppPin::enabled(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
