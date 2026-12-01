<?php

declare(strict_types=1);

namespace App\Providers\Filament\Concerns;

use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Filament\InitialsAvatarProvider;
use App\Support\Modules\ModuleRegistry;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Page;
use Filament\Panel;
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
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Core\Http\Middleware\EnsureInstalled;
use Modules\Core\Http\Middleware\SetLocale;
use Modules\Core\Theme\Colour;
use Modules\Core\Theme\ThemeCss;
use Modules\Identity\Panels\Admin\Pages\Login;
use Throwable;

/**
 * What every back-office panel shares (admin, union portal): brand name and
 * colours, the theme, inline avatars, the CSP-safe scope script (ADR-023), the
 * announcement, help markers, staff-style sign-in with a required authenticator
 * app, and the security middleware. Each panel adds its own id, path and pages.
 */
trait SharedPanelSetup
{
    /**
     * @param  list<class-string>  $beforeHeaders  middleware that runs just before SecurityHeaders (admin: the IP allowlist)
     */
    public static function shared(Panel $panel, array $beforeHeaders = []): Panel
    {
        return $panel
            ->login(Login::class)
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->brandName(fn (): string => (string) brand('name'))
            ->colors(fn (): array => ['primary' => Color::hex(self::primary())])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->spa(false)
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
                ...$beforeHeaders,
                SecurityHeaders::class,
                'throttle:web',
            ]);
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
     * Resources, pages and widgets from the `panels.{id}` and `widgets.{id}` lists of enabled module manifests.
     *
     * @return array{0: list<class-string<resource>>, 1: list<class-string<Page>>, 2: list<class-string<Widget>>}
     */
    protected function fromManifests(string $panelId): array
    {
        $resources = [];
        $pages = [];
        $widgets = [];

        foreach ($this->app->make(ModuleRegistry::class)->enabled() as $manifest) {
            foreach ($manifest->panels[$panelId] ?? [] as $class) {
                if (is_subclass_of($class, Resource::class)) {
                    $resources[] = $class;
                } elseif (is_subclass_of($class, Page::class)) {
                    $pages[] = $class;
                }
            }
            foreach ($manifest->widgets[$panelId] ?? [] as $class) {
                if (is_subclass_of($class, Widget::class)) {
                    $widgets[] = $class;
                }
            }
        }

        return [$resources, $pages, $widgets];
    }

    /**
     * Requires the `routes.{group}` file of each enabled module, each wrapped in
     * EnsureModuleEnabled for its module. Called inside a panel's route group (the
     * union panel's authenticated tenant routes), so the routes get the panel's
     * middleware, name prefix and URL prefix (ADR-033). Filament adds the
     * "authenticator required" middleware to its own pages only, so module routes
     * get it here (M4 close review: a password alone must not reach them).
     */
    public static function moduleRoutes(string $group, ?Panel $panel = null): void
    {
        $mfa = $panel !== null && $panel->isMultiFactorAuthenticationRequired()
            ? [$panel->getMultiFactorAuthenticationRequiredMiddleware()]
            : [];

        foreach (app(ModuleRegistry::class)->enabled() as $manifest) {
            if (! isset($manifest->routes[$group])) {
                continue;
            }

            Route::middleware([...$mfa, EnsureModuleEnabled::class.':'.$manifest->name])
                ->group($manifest->path($manifest->routes[$group]));
        }
    }

    /**
     * A host setting (core.hosts.*), or null to serve the panel under a path on the main host.
     * A missing database (composer scripts, first install) means the default.
     */
    protected static function hostSetting(string $key): ?string
    {
        try {
            $host = setting($key);
        } catch (Throwable) {
            return null;
        }

        return is_string($host) && $host !== '' ? $host : null;
    }
}
