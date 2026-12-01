<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Http\Middleware\AdminIpAllowlist;
use App\Providers\Filament\Concerns\SharedPanelSetup;
use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use Modules\Orgs\Http\Middleware\ApplyPlatformOrgContext;

/**
 * The staff admin panel. Resources, pages and dashboard widgets come only from the
 * `panels.admin` and `widgets.admin` lists of enabled module manifests; each page or
 * resource sets its own navigation group, label and permission. Staff sign in with
 * email and password and must set up an authenticator app (docs/SECURITY.md §1).
 * The parts shared with the union portal are in SharedPanelSetup.
 */
final class AdminPanelProvider extends PanelProvider
{
    use SharedPanelSetup;

    public function panel(Panel $panel): Panel
    {
        [$resources, $pages, $widgets] = $this->fromManifests('admin');
        $host = self::hostSetting('core.hosts.admin');

        // The allowlist also runs before sign-in, so it covers the sign-in page.
        $panel = self::shared($panel, beforeHeaders: [AdminIpAllowlist::class])
            ->default()
            ->id('admin')
            ->path($host === null ? 'admin' : '')
            ->databaseNotifications()
            ->resources($resources)
            ->pages($pages)
            ->widgets($widgets)
            // Persistent: Livewire requests from panel pages (actions, saves) pass the same checks.
            ->authMiddleware([
                AdminIpAllowlist::class,
                Authenticate::class,
                ApplyPlatformOrgContext::class,
            ], isPersistent: true)
            // Module controller routes (routes.admin, S4.12): behind the panel's sign-in, MFA and IP allowlist.
            ->authenticatedRoutes(fn (Panel $panel) => self::moduleRoutes('admin', $panel));

        return $host === null ? $panel : $panel->domain($host);
    }
}
