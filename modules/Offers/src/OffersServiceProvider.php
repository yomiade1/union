<?php

declare(strict_types=1);

namespace Modules\Offers;

use Illuminate\Support\ServiceProvider;
use Modules\Offers\Checklist\OfferTask;
use Modules\Offers\Contracts\RedemptionStats;
use Modules\Offers\Support\NoRedemptionsYet;
use Modules\Offers\Support\OffersPartnerDeals;
use Modules\Partners\Checklist\TaskHandlers;
use Modules\Partners\Contracts\PartnerDeals;
use Modules\Partners\Enums\RequirementType;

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
        // The reviewer workspace's "First deals" (S5.13).
        $this->app->bind(PartnerDeals::class, OffersPartnerDeals::class);
    }

    public function boot(TaskHandlers $handlers): void
    {
        // "Your first deal" on the partner checklist (S5.12): Partners declares the type, Offers handles it.
        $handlers->register(RequirementType::Offer, new OfferTask);
    }
}
