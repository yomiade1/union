<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Core\Http\Middleware\SetLocale;
use Modules\Core\Theme\AppIcon;

/**
 * GET /manifest.webmanifest: the installable app's details from brand and theme
 * settings. Cached for 5 minutes at most, so a brand change shows without a build.
 */
final class WebManifestController
{
    public function __invoke(): JsonResponse
    {
        $icons = [['src' => '/app-icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable']];
        if (AppIcon::hasLogo()) {
            foreach (AppIcon::SIZES as $size) {
                $icons[] = ['src' => "/app-icon-{$size}.png", 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => 'any maskable'];
            }
        }

        return response()->json([
            'name' => (string) brand('name'),
            'short_name' => (string) brand('short_name'),
            'start_url' => '/app',
            'scope' => '/',
            'display' => 'standalone',
            'lang' => SetLocale::htmlLang(),
            'background_color' => AppIcon::PAPER,
            'theme_color' => AppIcon::primary(),
            'icons' => $icons,
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=300',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
