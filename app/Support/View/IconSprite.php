<?php

declare(strict_types=1);

namespace App\Support\View;

/**
 * The URL of the icon sprite written by scripts/build-sprite.mjs, with a version
 * from the file's contents so a new build is fetched once and then cached.
 */
final class IconSprite
{
    private static ?string $url = null;

    public static function url(): string
    {
        if (self::$url === null) {
            $path = public_path('build/icons.svg');
            $version = is_file($path) ? substr((string) hash_file('sha256', $path), 0, 12) : 'none';
            self::$url = asset('build/icons.svg').'?v='.$version;
        }

        return self::$url;
    }

    public static function forget(): void
    {
        self::$url = null;
    }
}
