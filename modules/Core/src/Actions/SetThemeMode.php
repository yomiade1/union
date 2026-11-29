<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use InvalidArgumentException;
use Modules\Core\Theme\ThemeCss;
use Modules\Identity\Models\User;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Light, dark or follow the device (Me → Appearance). Saved on the signed-in
 * person (users.theme, so another browser follows it) and returned as the
 * `theme` cookie for this browser (1 year; plain, as the themeToggle script writes it too).
 */
final readonly class SetThemeMode
{
    private const int COOKIE_MINUTES = 60 * 24 * 365;

    /**
     * @throws InvalidArgumentException for a mode other than auto, light or dark
     */
    public function handle(?User $user, string $mode): Cookie
    {
        if (! in_array($mode, ThemeCss::MODES, true)) {
            throw new InvalidArgumentException("Unknown theme mode [{$mode}].");
        }

        if ($user !== null && ($user->getAttributes()['theme'] ?? null) !== $mode) {
            $user->forceFill(['theme' => $mode])->save();
        }

        return cookie(ThemeCss::COOKIE, $mode, self::COOKIE_MINUTES, httpOnly: false);
    }
}
