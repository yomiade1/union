<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Providers\Filament\Concerns\SharedPanelSetup;
use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use Modules\Orgs\Http\Middleware\ApplyTenantOrgContext;
use Modules\Orgs\Http\Middleware\EnsureUnionAgreementAccepted;
use Modules\Orgs\Models\Organisation;

/**
 * The union portal (UNI-01). Union admins sign in like staff (email, password,
 * authenticator app) and work in one of their organisations at a time, chosen
 * with the organisation switcher (Filament tenancy, by ulid). Pages and widgets
 * come only from the `panels.union` and `widgets.union` manifest lists. Rows are
 * limited by OrgScope (ApplyTenantOrgContext), not by Filament's tenant scoping:
 * resources here set `$isScopedToTenant = false`. No database notifications (the
 * inbox arrives in M8). Plain controller routes (native multipart uploads,
 * ADR-033) come from each module's `routes.union` file, loaded inside the
 * authenticated tenant group: names `filament.union.*`, URLs `/union/{tenant}/...`.
 */
final class UnionPanelProvider extends PanelProvider
{
    use SharedPanelSetup;

    public function panel(Panel $panel): Panel
    {
        [$resources, $pages, $widgets] = $this->fromManifests('union');
        $host = self::hostSetting('core.hosts.union');

        $panel = self::shared($panel)
            ->id('union')
            ->path($host === null ? 'union' : '')
            ->tenant(Organisation::class, slugAttribute: 'ulid')
            ->tenantMenu()
            ->resources($resources)
            ->pages($pages)
            ->widgets($widgets)
            ->authMiddleware([Authenticate::class], isPersistent: true)
            ->tenantMiddleware([ApplyTenantOrgContext::class], isPersistent: true)
            ->tenantMiddleware([EnsureUnionAgreementAccepted::class])
            ->authenticatedTenantRoutes(fn (Panel $panel) => self::moduleRoutes('union', $panel));

        return $host === null ? $panel : $panel->domain($host);
    }
}
