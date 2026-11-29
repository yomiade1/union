<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use App\Support\View\IconSprite;
use Illuminate\Http\Response;

/**
 * GET /sw.js: the service worker (resources/js/sw.js in the Core module) with its
 * version (sha1 of the build manifest, so every build replaces the cache) and the
 * app shell to precache: /offline, the built stylesheet and script, the icon
 * sprite and the app icon. Never cached by the browser's HTTP cache.
 */
final class ServiceWorkerController
{
    /** Vite entry points whose built files are precached. */
    private const array ENTRIES = ['resources/css/app.css', 'resources/js/app.js'];

    public function __invoke(): Response
    {
        $manifestPath = public_path('build/manifest.json');
        $manifest = is_file($manifestPath) ? (string) file_get_contents($manifestPath) : '';
        $entries = json_decode($manifest, true);

        $files = ['/offline'];
        foreach (self::ENTRIES as $entry) {
            $file = is_array($entries) && is_array($entries[$entry] ?? null) ? ($entries[$entry]['file'] ?? null) : null;
            if (is_string($file)) {
                $files[] = '/build/'.$file;
            }
        }
        $sprite = parse_url(IconSprite::url());
        $files[] = ($sprite['path'] ?? '/build/icons.svg').(isset($sprite['query']) ? '?'.$sprite['query'] : '');
        $files[] = '/app-icon.svg';

        $script = strtr((string) file_get_contents(base_path('modules/Core/resources/js/sw.js')), [
            '__VERSION__' => hash('sha1', $manifest),
            '__PRECACHE__' => (string) json_encode($files),
        ]);

        return response($script, 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/',
        ]);
    }
}
