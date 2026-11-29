<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureModuleEnabled;
use App\Providers\Filament\UnionPanelProvider;
use App\Providers\ModulesServiceProvider;
use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Models\User;

beforeEach(function () {
    $this->registry = new ModuleRegistry(
        new ModuleLoader(base_path('tests/Fixtures/modules/union-routes')),
        app(ConnectionResolverInterface::class),
    );
    app()->instance(ModuleRegistry::class, $this->registry);
});

/**
 * @return array<string, RoutingRoute>
 */
function fixtureUnionRoutes(): array
{
    Route::prefix('fixture-union')->name('fixture-union.')->group(fn () => UnionPanelProvider::moduleRoutes('union'));
    app('router')->getRoutes()->refreshNameLookups();

    return collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'fixture-union.'))
        ->keyBy(fn (RoutingRoute $route): string => (string) $route->getName())
        ->all();
}

it('loads the union route file of each enabled module that declares one', function () {
    $routes = fixtureUnionRoutes();

    expect(array_keys($routes))->toEqualCanonicalizing(['fixture-union.fixture.rota', 'fixture-union.fixture.spare'])
        ->and($routes['fixture-union.fixture.rota']->uri())->toBe('fixture-union/fixture-rota')
        ->and($routes['fixture-union.fixture.rota']->gatherMiddleware())->toContain(EnsureModuleEnabled::class.':Rota')
        ->and($routes['fixture-union.fixture.spare']->gatherMiddleware())->toContain(EnsureModuleEnabled::class.':Spare');
});

it('skips disabled modules', function () {
    $this->registry->disable('Spare', User::factory()->create());

    expect(array_keys(fixtureUnionRoutes()))->toBe(['fixture-union.fixture.rota']);
});

it('does not load union route files on the main site', function () {
    $provider = app()->getProvider(ModulesServiceProvider::class);
    expect($provider)->toBeInstanceOf(ModulesServiceProvider::class);
    $provider->bootModules($this->registry);
    app('router')->getRoutes()->refreshNameLookups();

    expect(Route::has('fixture.plain'))->toBeTrue()
        ->and(Route::has('fixture.rota'))->toBeFalse()
        ->and(collect(app('router')->getRoutes()->getRoutes())->contains(fn (RoutingRoute $route): bool => $route->uri() === 'fixture-rota'))->toBeFalse();
});

it('holds only the declared module routes in the union panel', function () {
    $moduleRoutes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'filament.union.'))
        ->filter(fn (RoutingRoute $route): bool => collect($route->gatherMiddleware())->contains(fn ($m): bool => is_string($m) && str_starts_with($m, EnsureModuleEnabled::class)))
        ->map(fn (RoutingRoute $route): string => (string) $route->getName())
        ->values()
        ->all();

    expect($moduleRoutes)->toBe(['filament.union.members.lists.upload', 'filament.union.members.payslips.show']);
});
