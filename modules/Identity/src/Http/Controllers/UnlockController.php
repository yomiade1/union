<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Identity\Actions\CheckAppPin;
use Modules\Identity\Actions\SetAppPin;
use Modules\Identity\Actions\SignOutMember;
use Modules\Identity\Exceptions\AppPinLocked;
use Modules\Identity\Http\Middleware\RequireAppPin;
use Modules\Identity\Models\User;

/**
 * /app/unlock (MEM-11): enter the app PIN, or forget it and sign in with a
 * code. The PIN is removed only once the code is checked (CodeController).
 */
final class UnlockController
{
    public const string HELP_KEY = 'identity.unlock';

    /** Set by "Forgot your PIN?"; the next code sign-in removes the PIN. */
    public const string RESET_KEY = 'identity.reset_pin';

    public function show(Request $request, CheckAppPin $check): View|RedirectResponse
    {
        $member = self::member($request);
        if ($member->getAttribute('app_pin_hash') === null) {
            return redirect()->intended('/app');
        }

        $lockedFor = $check->lockedFor($member);

        return view('identity::unlock', [
            'locked' => $lockedFor === null ? null : AppPinController::locked(new AppPinLocked($lockedFor)),
        ]);
    }

    public function store(Request $request, CheckAppPin $check): RedirectResponse
    {
        $member = self::member($request);
        if ($member->getAttribute('app_pin_hash') === null) {
            return redirect()->intended('/app');
        }

        $request->validate(['pin' => ['required', 'string']], ['pin.required' => __('identity.unlock.empty')]);

        try {
            $right = $check->handle($member, $request->string('pin')->toString());
        } catch (AppPinLocked $locked) {
            throw ValidationException::withMessages(['pin' => AppPinController::locked($locked)]);
        }

        if (! $right) {
            throw ValidationException::withMessages(['pin' => SetAppPin::wrong($check->attemptsLeft($member))]);
        }

        RequireAppPin::markUnlocked($request->session());

        return redirect()->intended('/app');
    }

    public function forgot(Request $request, SignOutMember $signOut): RedirectResponse
    {
        self::member($request);

        $signOut->handle($request);
        $request->session()->put(self::RESET_KEY, true);

        return redirect()->route('identity.sign_in');
    }

    private static function member(Request $request): User
    {
        abort_unless(RequireAppPin::enabled(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
