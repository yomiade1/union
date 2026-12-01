<?php

declare(strict_types=1);

namespace Modules\Partners;

use Illuminate\Support\ServiceProvider;
use Modules\Partners\Support\PartnerContext;

/**
 * Bindings for the Partners module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class PartnersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request or job: the partner portal sets it, PartnerScope reads it (ADR-037).
        $this->app->scoped(PartnerContext::class);
    }
}
