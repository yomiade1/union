<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\Response;
use Modules\Core\Theme\AppIcon;

/**
 * GET /app-icon.svg and /app-icon-{192|512}.png, from brand settings (no build).
 */
final class AppIconController
{
    public function svg(AppIcon $icon): Response
    {
        return response($icon->svg(), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public function png(AppIcon $icon, string $size): Response
    {
        $png = $icon->png((int) $size);
        abort_if($png === null, 404);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
