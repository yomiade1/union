<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Security\Hasher;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Lookup hashes cannot be made without HASH_KEY: fail early where it must be set.
        if ($this->app->environment(['production', 'testing'])) {
            Hasher::assertKey();
        }
    }
}
