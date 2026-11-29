<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Auth\AuthManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;

/**
 * Signs a member in after a right code (MEM-01): a new session id, and the
 * time of sign-in in the session.
 */
final readonly class SignInMember
{
    public const string SIGNED_IN_AT = 'identity.signed_in_at';

    public function __construct(private AuthManager $auth) {}

    public function handle(Request $request, User $member): void
    {
        $this->auth->guard('web')->login($member);
        $request->session()->regenerate();
        $request->session()->put(self::SIGNED_IN_AT, Carbon::now()->toIso8601String());
    }
}
