<?php

declare(strict_types=1);

namespace Modules\Offers;

use Illuminate\Support\ServiceProvider;

/**
 * Bindings for the Offers module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class OffersServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
