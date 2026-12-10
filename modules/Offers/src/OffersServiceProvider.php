<?php

declare(strict_types=1);

namespace Modules\Offers;

use Illuminate\Support\ServiceProvider;
use Modules\Offers\Contracts\RedemptionStats;
use Modules\Offers\Support\NoRedemptionsYet;

/**
 * Bindings for the Offers module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class OffersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Zero counts until the redemptions table arrives (S5.15).
        $this->app->bindIf(RedemptionStats::class, NoRedemptionsYet::class);
    }

    public function boot(): void {}
}
