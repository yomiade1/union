<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Security\Hasher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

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
        $production = $this->app->isProduction();

        // Checked first, so a refused boot changes nothing.
        if ($production) {
            $this->assertProductionConfig();
        }

        // Lookup hashes cannot be made without HASH_KEY: fail early where it must be set.
        if ($this->app->environment(['production', 'testing'])) {
            Hasher::assertKey();
        }

        DB::prohibitDestructiveCommands($production);

        if ($production) {
            URL::forceScheme('https');
        }

        // shouldBeStrict(false) also allows silently discarded attributes, so that is switched back on after it.
        Model::shouldBeStrict(! $production);
        Model::preventSilentlyDiscardingAttributes();

        $testing = $this->app->runningUnitTests();
        Password::defaults(function () use ($testing): Password {
            $rule = Password::min(10)->letters()->numbers();

            return $testing ? $rule : $rule->uncompromised();
        });
    }

    private function assertProductionConfig(): void
    {
        $config = $this->app->make('config');

        if ($config->get('app.debug') === true) {
            throw new RuntimeException('APP_DEBUG must be false in production.');
        }

        $key = $config->get('app.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('APP_KEY must be set in production.');
        }
    }
}
