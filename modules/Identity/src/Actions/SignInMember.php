<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Auth\AuthManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Identity\Http\Middleware\RequireAppPin;
use Modules\Identity\Models\User;
use Modules\Identity\Support\DeviceCookies;

/**
 * Signs a member in after a right code (MEM-01): a new session id, the time of
 * sign-in in the session, and this browser recorded and trusted (RegisterDevice)
 * with its device and token cookies queued.
 */
final readonly class SignInMember
{
    public const string SIGNED_IN_AT = 'identity.signed_in_at';

    public function __construct(private AuthManager $auth, private RegisterDevice $devices) {}

    public function handle(Request $request, User $member): void
    {
        $this->auth->guard('web')->login($member);
        $request->session()->regenerate();
        $request->session()->put(self::SIGNED_IN_AT, Carbon::now()->toIso8601String());
        // The code is the stronger check: the app PIN is not asked straight after it.
        RequireAppPin::markUnlocked($request->session());

        // Every code sign-in trusts this browser (ADR-026).
        [$device, $token] = $this->devices->handle($member, $request);
        if ($device->trusted_until !== null) {
            DeviceCookies::queueToken($token, $device->trusted_until);
        }
    }
}
