<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Providers\Filament\Concerns\SharedPanelSetup;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Modules\Partners\Http\Middleware\ApplyTenantPartnerContext;
use Modules\Partners\Http\Middleware\EnsurePartnerContactConfirmed;
use Modules\Partners\Http\Middleware\LimitPhoneSessions;
use Modules\Partners\Http\Middleware\RequirePartnerMfa;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PhoneSignIn;

/**
 * The partner portal (PTR-08, ADR-038). Partner accounts sign in like staff
 * (email, password, authenticator app while partners.portal.mfa_required is
 * on) and work in one of their partners at a time, chosen with the tenant menu
 * (Filament tenancy, by ulid; the list and the per-request check come from the
 * Partners module's TenantDirectory). Pages and widgets come only from the
 * `panels.partner` and `widgets.partner` manifest lists. Rows are limited by
 * PartnerScope (ApplyTenantPartnerContext), not by Filament's tenant scoping:
 * resources here set `$isScopedToTenant = false`. No database notifications,
 * registration or global search. Plain controller routes come from each
 * module's `routes.partner` file, loaded inside the authenticated tenant
 * group: names `filament.partner.*`, URLs `/partner/{tenant}/...`. Until a
 * person's email (and, for those who manage it, the partner's contact phone)
 * is confirmed, every tenant page sends them to partners.confirm (S4.06).
 * A cashier may instead sign in with a phone and a text code (S5.09); that
 * session reaches only the cashier routes (LimitPhoneSessions).
 */
final class PartnerPanelProvider extends PanelProvider
{
    use SharedPanelSetup;

    public function panel(Panel $panel): Panel
    {
        [$resources, $pages, $widgets] = $this->fromManifests('partner');
        $host = self::hostSetting('core.hosts.partner');

        // The set-up route and its middleware are registered once; RequirePartnerMfa
        // reads the setting on each request, so turning it off needs no restart.
        $panel = self::shared($panel)
            ->id('partner')
            ->path($host === null ? 'partner' : '')
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequirePartnerMfa::class)
            ->tenant(Partner::class, slugAttribute: 'ulid')
            ->tenantMenu()
            ->resources($resources)
            ->pages($pages)
            ->widgets($widgets)
            ->globalSearch(false)
            // "Sign in with your phone (cashiers)" under the sign-in form (S5.09).
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): View|string => PhoneSignIn::enabled() ? view('partners::staff-sign-in.link') : '')
            ->authMiddleware([Authenticate::class, LimitPhoneSessions::class], isPersistent: true)
            ->tenantMiddleware([ApplyTenantPartnerContext::class, EnsurePartnerContactConfirmed::class], isPersistent: true)
            ->authenticatedTenantRoutes(fn (Panel $panel) => self::moduleRoutes('partner', $panel));

        return $host === null ? $panel : $panel->domain($host);
    }
}
