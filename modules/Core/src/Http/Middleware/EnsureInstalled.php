<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Install\InstallState;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until setup has finished, every page sends people to the installer. After
 * that, the installer is gone: /install answers 404 (PLT-01).
 *
 * First in the web group and in the admin panel's middleware.
 */
final readonly class EnsureInstalled
{
    /** Paths that work before setup: the health check, built assets, fonts, the language choice and the app's manifest, icons, service worker and offline page. */
    public const array OPEN = ['up', 'build/*', 'fonts/*', 'locale', 'locale/*', 'manifest.webmanifest', 'sw.js', 'app-icon*', 'offline'];

    public function __construct(private InstallState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        $installer = $request->is('install', 'install/*');

        if ($this->state->installed()) {
            abort_if($installer, 404);

            return $next($request);
        }

        if ($installer || $request->is(...self::OPEN) || self::isLivewire($request)) {
            return $next($request);
        }

        return redirect('/install');
    }

    /**
     * The installer is a Livewire component: its update requests and script must
     * get through. Every other component sits behind sign-in, and nobody can sign
     * in before setup.
     */
    private static function isLivewire(Request $request): bool
    {
        return $request->routeIs('default-livewire.update')
            || $request->is('livewire-*/livewire*');
    }
}
