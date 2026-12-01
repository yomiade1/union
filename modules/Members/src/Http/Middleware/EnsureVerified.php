<?php

declare(strict_types=1);

namespace Modules\Members\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Support\MemberAccess;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `member.verified` (S3.11): confirmed members only; everyone else gets
 * 403 (the "No permission" message). Appended per route, never to `member-app`.
 */
final class EnsureVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || MemberAccess::standing($user) !== MemberStanding::Verified) {
            abort(403, __('identity.errors.no_permission'));
        }

        return $next($request);
    }
}
