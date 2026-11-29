<?php

declare(strict_types=1);

namespace Modules\Orgs;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Policies\OrganisationPolicy;

/**
 * Bindings for the Orgs module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class OrgsServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Gate::policy(Organisation::class, OrganisationPolicy::class);
    }
}
