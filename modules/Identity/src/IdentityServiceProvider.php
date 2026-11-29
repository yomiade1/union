<?php

declare(strict_types=1);

namespace Modules\Identity;

use App\Console\Commands\PermissionsSyncCommand;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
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
    public function register(): void {}

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([PermissionsSyncCommand::class]);
        }
    }
}
