<?php

declare(strict_types=1);

namespace Modules\Core\Theme;

use GdImage;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Throwable;

/**
 * The app icon from brand settings (PWA manifest, favicon): an SVG square in
 * theme.primary with the first letter of brand.short_name, and PNG icons made
 * from brand.logo (centred on the paper colour with 10% padding, the maskable
 * safe zone), cached on the public disk by logo path and size.
 */
final readonly class AppIcon
{
    public const array SIZES = [192, 512];

    /** The light theme's paper colour (--color-bg in resources/css/tokens.css). */
    public const string PAPER = '#F5F2EA';

    /** PAPER as red, green, blue. */
    private const array PAPER_RGB = [245, 242, 234];

    public function __construct(private Filesystems $files) {}

    public function svg(): string
    {
        $primary = self::primary();
        $on = Contrast::best($primary, ThemeCss::ON_CANDIDATES);
        $name = trim((string) brand('short_name'));
        $letter = e(mb_strtoupper(mb_substr($name !== '' ? $name : (string) brand('name'), 0, 1)));

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">'
            .'<rect width="512" height="512" fill="'.$primary.'"/>'
            .'<text x="256" y="256" dy=".35em" text-anchor="middle" font-family="system-ui,-apple-system,\'Segoe UI\',Roboto,sans-serif"'
            .' font-size="300" font-weight="700" fill="'.$on.'">'.$letter.'</text></svg>';
    }

    public static function primary(): string
    {
        $primary = setting('theme.primary');

        return is_string($primary) && preg_match('/^#[0-9A-Fa-f]{6}$/', $primary) === 1 ? strtoupper($primary) : ThemeCss::DEFAULTS['theme.primary'];
    }

    public static function hasLogo(): bool
    {
        return self::logo() !== null;
    }

    /**
     * The PNG bytes at $size from the logo, or null with no logo, or one GD cannot read.
     */
    public function png(int $size): ?string
    {
        $logo = self::logo();
        $size = match ($size) {
            192 => 192,
            512 => 512,
            default => null,
        };
        if ($logo === null || $size === null) {
            return null;
        }

        $disk = $this->files->disk('public');
        $cached = 'app-icons/'.hash('sha1', $logo).'-'.$size.'.png';
        if ($disk->exists($cached)) {
            return $disk->get($cached);
        }

        $source = $disk->exists($logo) ? $disk->get($logo) : null;
        $png = $source === null ? null : self::render($source, $size);
        if ($png !== null) {
            $disk->put($cached, $png);
        }

        return $png;
    }

    private static function logo(): ?string
    {
        $logo = setting('brand.logo');

        return is_string($logo) && $logo !== '' ? $logo : null;
    }

    /**
     * @param  192|512  $size
     */
    private static function render(string $source, int $size): ?string
    {
        try {
            $image = @imagecreatefromstring($source);
        } catch (Throwable) {
            return null;
        }
        if (! $image instanceof GdImage) {
            return null;
        }

        $canvas = imagecreatetruecolor($size, $size);
        [$r, $g, $b] = self::PAPER_RGB;
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, $r, $g, $b));

        $box = (int) round($size * 0.8);
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min($box / $width, $box / $height);
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        imagecopyresampled($canvas, $image, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, $width, $height);

        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }
}
