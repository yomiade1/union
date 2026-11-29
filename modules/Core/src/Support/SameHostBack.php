<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Illuminate\Http\Request;

/**
 * Where to send someone back to after a small setting change (language, theme):
 * a `back` path given with the request, else the page they came from (Referer),
 * on this host only. Anything else goes to /.
 */
final class SameHostBack
{
    public static function url(Request $request): string
    {
        $back = $request->query('back', $request->input('back'));
        if (is_string($back) && self::isLocalPath($back)) {
            return $back;
        }

        $previous = $request->headers->get('referer');
        if (! is_string($previous) || $previous === '') {
            return '/';
        }

        $parts = parse_url($previous);
        if ($parts === false || ! isset($parts['host']) || strcasecmp($parts['host'], $request->getHost()) !== 0
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return '/';
        }

        $path = $parts['path'] ?? '/';
        if (! self::isLocalPath($path)) {
            return '/';
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * A path on this host: starts with one slash (//other.example or /\\other would leave it), no scheme, no control characters.
     */
    private static function isLocalPath(string $path): bool
    {
        return preg_match('#^/(?![/\\\\])[^\s\x00-\x1F\\\\]*$#', $path) === 1;
    }
}
