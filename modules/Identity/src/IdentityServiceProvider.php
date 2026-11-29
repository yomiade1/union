<?php

declare(strict_types=1);

namespace Modules\Identity;

use App\Console\Commands\PermissionsSyncCommand;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Codes\UnavailableWhatsAppCodeSender;
use Modules\Identity\Codes\WhatsAppCodeSender;
use Modules\Identity\Http\Middleware\EnsureMember;
use Modules\Identity\Models\User;
use Modules\Identity\Policies\RolePolicy;
use Modules\Identity\Policies\UserPolicy;
use Spatie\Permission\Models\Role;

/**
 * Bindings for the Identity module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // M8 binds the real WhatsApp sender.
        $this->app->bind(WhatsAppCodeSender::class, UnavailableWhatsAppCodeSender::class);
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);

        // Member app routes use the `member-app` group (docs/ARCHITECTURE.md §2).
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('member', EnsureMember::class);
        $router->middlewareGroup('member-app', ['auth', 'member']);

        if ($this->app->runningInConsole()) {
            $this->commands([PermissionsSyncCommand::class]);
        }
    }
}
