<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Member app routes (alias `app.pin`, last in `member-app`): a member with an
 * app PIN is sent to /app/unlock when the session was resumed on a trusted
 * device (no unlock time yet) or was left for longer than
 * identity.app_pin.idle_minutes. Every request that passes counts as use.
 */
final class RequireAppPin
{
    /** Unix time the app was last unlocked or used. */
    public const string SESSION_KEY = 'identity.pin_ok_at';

    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();
        if (! self::enabled() || ! $member instanceof User || $member->getAttribute('app_pin_hash') === null) {
            return $next($request);
        }

        $session = $request->session();
        $okAt = $session->get(self::SESSION_KEY);
        $idleSince = Carbon::now()->getTimestamp() - self::idleMinutes() * 60;
        if (! is_int($okAt) || $okAt < $idleSince) {
            $session->forget(self::SESSION_KEY);

            return redirect()->guest(route('identity.unlock'));
        }

        self::markUnlocked($session);

        return $next($request);
    }

    public static function markUnlocked(Session $session): void
    {
        $session->put(self::SESSION_KEY, Carbon::now()->getTimestamp());
    }

    public static function enabled(): bool
    {
        return setting('identity.app_pin_enabled') === true;
    }

    private static function idleMinutes(): int
    {
        return (int) setting('identity.app_pin.idle_minutes');
    }
}
