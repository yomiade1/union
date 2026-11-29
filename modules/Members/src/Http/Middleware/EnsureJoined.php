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
 * Alias `member.joined` (S3.11): a person with no member record is sent to the
 * union picker. Everyone else passes. Appended per route, never to `member-app`.
 */
final class EnsureJoined
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && MemberAccess::standing($user) === MemberStanding::None) {
            return redirect()->route('members.join.union');
        }

        return $next($request);
    }
}
