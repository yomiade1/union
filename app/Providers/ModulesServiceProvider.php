<?php

declare(strict_types=1);

namespace App\Providers;

use App\Console\Commands\ModuleMakeCommand;
use App\Console\Commands\ModulesCacheCommand;
use App\Console\Commands\ModulesClearCommand;
use App\Console\Commands\PlatformSyncCommand;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleManifest;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;

/**
 * Wires every module from its manifest (docs/ARCHITECTURE.md §3). Nothing a
 * module provides is registered anywhere else.
 */
final class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleLoader::class, fn (Application $app): ModuleLoader => new ModuleLoader(
            $app->basePath('modules'),
            $app->bootstrapPath('cache/modules.php'),
        ));

        $this->app->singleton(ModuleRegistry::class, fn (Application $app): ModuleRegistry => new ModuleRegistry(
            $app->make(ModuleLoader::class),
            $app->make('db'),
        ));

        foreach ($this->app->make(ModuleRegistry::class)->enabled() as $manifest) {
            foreach ($manifest->providers as $provider) {
                $this->app->register($provider);
            }
        }
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                ModuleMakeCommand::class,
                ModulesCacheCommand::class,
                ModulesClearCommand::class,
                PlatformSyncCommand::class,
            ]);
        }

        $this->optimizes(optimize: 'modules:cache', clear: 'modules:clear', key: 'modules');

        $this->bootModules($this->app->make(ModuleRegistry::class));
    }

    /**
     * Loads migrations for every module, and routes, views, translations,
     * listeners and scheduled jobs for enabled modules.
     */
    public function bootModules(ModuleRegistry $registry): void
    {
        foreach ($registry->all() as $manifest) {
            if (is_dir($manifest->path('database/migrations'))) {
                $this->loadMigrationsFrom($manifest->path('database/migrations'));
            }
        }

        foreach ($registry->enabled() as $manifest) {
            $this->bootRoutes($manifest);
            $this->bootViews($manifest);
            $this->bootTranslations($manifest);
            $this->bootListeners($manifest);
            $this->bootSchedule($manifest);
        }
    }

    private function bootRoutes(ModuleManifest $manifest): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $guard = EnsureModuleEnabled::class.':'.$manifest->name;

        if (isset($manifest->routes['web'])) {
            Route::middleware(['web', $guard])->group($manifest->path($manifest->routes['web']));
        }

        if (isset($manifest->routes['api'])) {
            Route::middleware(['api', $guard])->prefix('api')->group($manifest->path($manifest->routes['api']));
        }
    }

    private function bootViews(ModuleManifest $manifest): void
    {
        if (is_dir($manifest->path('resources/views'))) {
            $this->loadViewsFrom($manifest->path('resources/views'), $manifest->key());
        }
    }

    private function bootTranslations(ModuleManifest $manifest): void
    {
        $path = $manifest->path('lang');
        if (! is_dir($path)) {
            return;
        }

        $this->callAfterResolving('translator', function (Translator $translator) use ($path): void {
            $loader = $translator->getLoader();
            if ($loader instanceof FileLoader) {
                $loader->addPath($path);
            }
        });
    }

    private function bootListeners(ModuleManifest $manifest): void
    {
        if ($manifest->events === []) {
            return;
        }

        $events = $this->app->make(Dispatcher::class);
        foreach ($manifest->events as $event => $listeners) {
            foreach ($listeners as $listener) {
                $events->listen($event, $listener);
            }
        }
    }

    private function bootSchedule(ModuleManifest $manifest): void
    {
        if ($manifest->schedule === []) {
            return;
        }

        $this->app->booted(function () use ($manifest): void {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) use ($manifest): void {
                foreach ($manifest->schedule as $item) {
                    $events = [];
                    if ($item['command'] !== null) {
                        $events[] = $schedule->command($item['command']);
                    } elseif ($item['job'] !== null) {
                        foreach ($item['queues'] === [] ? [null] : $item['queues'] as $queue) {
                            // One name per queue: onOneServer keys its lock on the name.
                            $event = $schedule->job($item['job'], $queue);
                            $events[] = $queue === null ? $event : $event->name($item['job'].'@'.$queue);
                        }
                    }
                    foreach ($events as $event) {
                        $event->cron($item['cron'])->timezone($item['timezone'] ?? config('app.timezone'))->onOneServer();
                    }
                }
            });
        });
    }
}
