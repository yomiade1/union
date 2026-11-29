<?php

declare(strict_types=1);

namespace Modules\Orgs;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Policies\OrganisationPolicy;
use Modules\Orgs\Support\OrgContext;

/**
 * Bindings for the Orgs module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class OrgsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request or job: middleware sets it, OrgScope reads it (ADR-028).
        $this->app->scoped(OrgContext::class);
    }

    public function boot(): void
    {
        Gate::policy(Organisation::class, OrganisationPolicy::class);
    }
}
