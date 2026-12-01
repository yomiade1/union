<?php

declare(strict_types=1);

namespace Modules\Partners;

use Illuminate\Support\ServiceProvider;

/**
 * Bindings for the Partners module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class PartnersServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
