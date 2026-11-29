<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Core\Http\Middleware\SetLocale;
use Modules\Identity\Models\User;

/**
 * GET /locale/{code}: remembers the chosen language in the `locale` cookie (and on
 * the signed-in user) and goes back to the page it came from, on this host only.
 */
final class LocaleController
{
    private const int COOKIE_MINUTES = 60 * 24 * 365;

    public function __invoke(Request $request, string $code): RedirectResponse
    {
        abort_unless(in_array($code, SetLocale::allowed(), true), 404);

        $user = $request->user();
        if ($user instanceof User && ($user->getAttributes()['locale'] ?? null) !== $code) {
            $user->forceFill(['locale' => $code])->save();
        }

        return redirect()->to(self::back($request))
            ->withCookie(cookie(SetLocale::COOKIE, $code, self::COOKIE_MINUTES));
    }

    private static function back(Request $request): string
    {
        $previous = $request->headers->get('referer');
        if (! is_string($previous) || $previous === '') {
            return '/';
        }

        $parts = parse_url($previous);
        if ($parts === false || ! isset($parts['host']) || strcasecmp($parts['host'], $request->getHost()) !== 0
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return '/';
        }

        // A path such as //other.example would leave the host.
        $path = $parts['path'] ?? '/';
        if (preg_match('#^/(?![/\\\\])#', $path) !== 1) {
            return '/';
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
