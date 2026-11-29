<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Core\Http\Middleware\SetLocale;
use Modules\Core\Support\SameHostBack;
use Modules\Identity\Models\User;

/**
 * GET /locale/{code}, or GET /locale?code=… (the welcome screen's form): remembers
 * the chosen language in the `locale` cookie (and on the signed-in user) and goes
 * back to the page it came from (or `back`), on this host only.
 */
final class LocaleController
{
    private const int COOKIE_MINUTES = 60 * 24 * 365;

    public function __invoke(Request $request, ?string $code = null): RedirectResponse
    {
        $code ??= $request->query('code');
        abort_unless(is_string($code) && in_array($code, SetLocale::allowed(), true), 404);

        $user = $request->user();
        if ($user instanceof User && ($user->getAttributes()['locale'] ?? null) !== $code) {
            $user->forceFill(['locale' => $code])->save();
        }

        return redirect()->to(SameHostBack::url($request))
            ->withCookie(cookie(SetLocale::COOKIE, $code, self::COOKIE_MINUTES));
    }
}
