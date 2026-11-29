<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Member app routes (alias `member`): only active members. Staff and other
 * accounts get 403; a member who is no longer active is signed out.
 */
final class EnsureMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        if ($user->type !== UserType::Member) {
            abort(403, __('identity.errors.no_permission'));
        }

        if ($user->status !== UserStatus::Active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('identity.sign_in')
                ->withErrors(['phone' => __(CodeFailure::AccountSuspended->messageKey())]);
        }

        return $next($request);
    }
}
