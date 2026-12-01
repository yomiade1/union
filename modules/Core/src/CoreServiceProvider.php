<?php

declare(strict_types=1);

namespace Modules\Core;

use App\Console\Commands\AuditVerifyCommand;
use App\Console\Commands\LangMissingCommand;
use App\Console\Commands\SettingsSyncCommand;
use App\Console\Commands\TermsSyncCommand;
use App\Support\Modules\ModuleRegistry;
use App\Support\Settings\SettingsRegistry;
use App\Support\Settings\SettingsRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\Core\Flags\FeatureFlags;
use Modules\Core\Http\Middleware\ClearOfflineData;
use Modules\Core\Install\InstallState;
use Modules\Core\Install\InstallWizard;
use Modules\Core\Taxonomy\Terms;

/**
 * Bindings for the Core module. Routes, views, translations, listeners and
 * scheduled jobs are wired from module.php, not here.
 */
final class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Definitions come from the modules known at boot (the registry is already built by then).
        $modules = $this->app->make(ModuleRegistry::class);
        $this->app->singleton(SettingsRegistry::class, fn (): SettingsRegistry => new SettingsRegistry($modules));

        $this->app->singleton(SettingsRepository::class, fn (Application $app): SettingsRepository => new SettingsRepository(
            $app->make(SettingsRegistry::class),
            $app->make('db'),
            $app->make('cache.store'),
            $app->make('encrypter'),
        ));

        $this->app->singleton(FeatureFlags::class);
        $this->app->singleton(Media\PublicImageCache::class);
        $this->app->singleton(InstallState::class, fn (): InstallState => InstallState::fromSettings());
        // One per request or job, so each taxonomy is read once (S4.01).
        $this->app->scoped(Terms::class);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('offline.clear', ClearOfflineData::class);
        Livewire::component('core.install-wizard', InstallWizard::class);

        if ($this->app->runningInConsole()) {
            $this->commands([AuditVerifyCommand::class, SettingsSyncCommand::class, LangMissingCommand::class, TermsSyncCommand::class]);
        }
    }
}
