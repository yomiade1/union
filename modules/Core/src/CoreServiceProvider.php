<?php

declare(strict_types=1);

namespace Modules\Core;

use Illuminate\Support\ServiceProvider;

/**
 * Bindings for the Core module. Routes, views, translations, listeners and
 * scheduled jobs are wired from module.php, not here.
 */
final class CoreServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
