<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Core\Support\SameHostBack;

/**
 * "Check it's you" (S3.20, SECURITY §1, THREAT-MODEL T3): sensitive member
 * actions need a text-message code entered in the last members.reauth_minutes.
 * The time of the last check is kept in the session (unix seconds).
 */
final class MemberReauth
{
    public const string SESSION_KEY = 'members.reauth_at';

    /** Where the confirm page returns to when `back` is missing or not a path on this host. */
    public const string DEFAULT_BACK = '/app/me/data';

    public static function fresh(Request $request): bool
    {
        $at = $request->session()->get(self::SESSION_KEY);

        $now = now()->getTimestamp();

        return is_int($at) && $at <= $now && $now - $at < self::minutes() * 60;
    }

    /**
     * Null when the check is fresh; otherwise the redirect to the confirm page.
     */
    public static function require(Request $request, string $back): ?RedirectResponse
    {
        if (self::fresh($request)) {
            return null;
        }

        return redirect('/app/me/confirm?back='.urlencode(self::back($back)));
    }

    public static function mark(Request $request): void
    {
        $request->session()->put(self::SESSION_KEY, now()->getTimestamp());
    }

    /** A local path on this host, or the default. */
    public static function back(mixed $back): string
    {
        return is_string($back) && SameHostBack::isLocalPath($back) ? $back : self::DEFAULT_BACK;
    }

    public static function minutes(): int
    {
        $minutes = setting('members.reauth_minutes');

        return is_int($minutes) && $minutes > 0 ? $minutes : 10;
    }
}
