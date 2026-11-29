<?php

declare(strict_types=1);

namespace Modules\Members;

use Illuminate\Support\ServiceProvider;

/**
 * Bindings for the Members module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class MembersServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
