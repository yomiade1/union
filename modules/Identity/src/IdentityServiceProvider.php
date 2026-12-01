<?php

declare(strict_types=1);

namespace Modules\Identity;

use App\Console\Commands\PermissionsSyncCommand;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Codes\UnavailableWhatsAppCodeSender;
use Modules\Identity\Codes\WhatsAppCodeSender;
use Modules\Identity\Http\Middleware\EnsureMember;
use Modules\Identity\Http\Middleware\RequireAppPin;
use Modules\Identity\Http\Middleware\RestoreMemberSession;
use Modules\Identity\Http\Middleware\TrackMemberDevice;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Identity\Policies\DevicePolicy;
use Modules\Identity\Policies\RolePolicy;
use Modules\Identity\Policies\UserPolicy;
use Modules\Identity\Support\PanelTenants;
use Spatie\Permission\Models\Role;

/**
 * Bindings for the Identity module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class IdentityServiceProvider extends ServiceProvider
{
    /** Middleware for member pages: Cache-Control no-store, private. */
    public const string NO_STORE = 'member.no_store:no_store;private';

    public function register(): void
    {
        // M8 binds the real WhatsApp sender.
        $this->app->bind(WhatsAppCodeSender::class, UnavailableWhatsAppCodeSender::class);

        // Tenant directories of panels other than the union portal (ADR-038).
        $this->app->singleton(PanelTenants::class);
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Device::class, DevicePolicy::class);

        // Member app routes use the `member-app` group (docs/ARCHITECTURE.md §2).
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('member', EnsureMember::class);
        $router->aliasMiddleware('member.restore', RestoreMemberSession::class);
        $router->aliasMiddleware('member.device', TrackMemberDevice::class);
        $router->aliasMiddleware('app.pin', RequireAppPin::class);
        // Member pages hold personal data: no-store keeps them out of the browser's
        // disk and back-forward caches (Back after sign-out or a PIN lock shows nothing).
        $router->aliasMiddleware('member.no_store', SetCacheHeaders::class);
        $router->middlewareGroup('member-app', [self::NO_STORE, 'member.restore', 'auth', 'member', 'member.device', 'app.pin']);
        // `auth` is in the framework's priority list and would be moved in front of
        // member.restore; a trusted device must be resumed before `auth` looks.
        $this->app->make(HttpKernel::class)->addToMiddlewarePriorityBefore(AuthenticatesRequests::class, RestoreMemberSession::class);

        if ($this->app->runningInConsole()) {
            $this->commands([PermissionsSyncCommand::class]);
        }
    }
}
