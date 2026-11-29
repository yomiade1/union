<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Http\Middleware\AdminIpAllowlist;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Filament\InitialsAvatarProvider;
use App\Support\Modules\ModuleRegistry;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Resources\Resource;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Core\Http\Middleware\EnsureInstalled;
use Modules\Core\Http\Middleware\SetLocale;
use Modules\Core\Theme\Colour;
use Modules\Core\Theme\ThemeCss;
use Modules\Identity\Panels\Admin\Pages\Login;
use Modules\Orgs\Http\Middleware\ApplyPlatformOrgContext;
use Throwable;

/**
 * The staff admin panel. Resources, pages and dashboard widgets come only from the
 * `panels.admin` and `widgets.admin` lists of enabled module manifests; each page or
 * resource sets its own navigation group, label and permission. Staff sign in with
 * email and password and must set up an authenticator app (docs/SECURITY.md §1).
 */
final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        [$resources, $pages, $widgets] = $this->fromManifests();
        $host = $this->adminHost();

        $panel = $panel
            ->default()
            ->id('admin')
            ->path($host === null ? 'admin' : '')
            ->login(Login::class)
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->brandName(fn (): string => (string) brand('name'))
            ->colors(fn (): array => ['primary' => Color::hex(self::primary())])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->databaseNotifications()
            ->spa(false)
            ->resources($resources)
            ->pages($pages)
            ->widgets($widgets)
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.admin.csp-scope'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => self::themeStyle())
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => Blade::render('<x-announcement />'))
            ->renderHook(PanelsRenderHook::PAGE_START, fn (array $scopes): string => self::helpMarker($scopes))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn (array $scopes): string => self::helpMarker($scopes))
            ->middleware([
                EnsureInstalled::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                SetLocale::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                // Also before sign-in, so the allowlist covers the sign-in page.
                AdminIpAllowlist::class,
                SecurityHeaders::class,
                'throttle:web',
            ])
            // Persistent: Livewire requests from panel pages (actions, saves) pass the same checks.
            ->authMiddleware([
                AdminIpAllowlist::class,
                Authenticate::class,
                ApplyPlatformOrgContext::class,
            ], isPersistent: true);

        return $host === null ? $panel : $panel->domain($host);
    }

    /**
     * theme.primary, or the default when settings cannot be read yet (no database).
     */
    public static function primary(): string
    {
        try {
            $primary = setting('theme.primary');
        } catch (Throwable) {
            return ThemeCss::DEFAULTS['theme.primary'];
        }

        return is_string($primary) && Colour::isHex($primary) ? $primary : ThemeCss::DEFAULTS['theme.primary'];
    }

    /**
     * The side rail and highlighter colours from the theme settings, as a nonce'd style.
     */
    public static function themeStyle(): string
    {
        try {
            $css = app(ThemeCss::class)->panelCss();
        } catch (Throwable) {
            return '';
        }

        return $css === '' ? '' : '<style nonce="'.e(csp_nonce()).'">'.$css.'</style>';
    }

    /**
     * A hidden marker with the screen's help key (the HELP_KEY constant of a page or
     * its resource), so help content can be attached to it.
     *
     * @param  array<mixed>  $scopes  class names Filament passes to render hooks
     */
    public static function helpMarker(array $scopes): string
    {
        foreach ($scopes as $scope) {
            if (is_string($scope) && defined($scope.'::HELP_KEY')) {
                $key = constant($scope.'::HELP_KEY');

                return is_string($key) ? '<div hidden data-help="'.e($key).'"></div>' : '';
            }
        }

        return '';
    }

    /**
     * @return array{0: list<class-string<resource>>, 1: list<class-string<Page>>, 2: list<class-string<Widget>>}
     */
    private function fromManifests(): array
    {
        $resources = [];
        $pages = [];
        $widgets = [];

        foreach ($this->app->make(ModuleRegistry::class)->enabled() as $manifest) {
            foreach ($manifest->panels['admin'] ?? [] as $class) {
                if (is_subclass_of($class, Resource::class)) {
                    $resources[] = $class;
                } elseif (is_subclass_of($class, Page::class)) {
                    $pages[] = $class;
                }
            }
            foreach ($manifest->widgets['admin'] ?? [] as $class) {
                if (is_subclass_of($class, Widget::class)) {
                    $widgets[] = $class;
                }
            }
        }

        return [$resources, $pages, $widgets];
    }

    /**
     * core.hosts.admin, or null to serve the panel at /admin. A missing database
     * (composer scripts, first install) means the default.
     */
    private function adminHost(): ?string
    {
        try {
            $host = setting('core.hosts.admin');
        } catch (Throwable) {
            return null;
        }

        return is_string($host) && $host !== '' ? $host : null;
    }
}
