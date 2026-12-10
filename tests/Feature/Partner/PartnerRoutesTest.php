<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureModuleEnabled;
use App\Providers\Filament\PartnerPanelProvider;
use App\Providers\ModulesServiceProvider;
use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Models\User;

beforeEach(function () {
    $this->registry = new ModuleRegistry(
        new ModuleLoader(base_path('tests/Fixtures/modules/partner-routes')),
        app(ConnectionResolverInterface::class),
    );
    app()->instance(ModuleRegistry::class, $this->registry);
});

/**
 * @return array<string, RoutingRoute>
 */
function fixturePartnerRoutes(): array
{
    Route::prefix('fixture-partner')->name('fixture-partner.')->group(fn () => PartnerPanelProvider::moduleRoutes('partner'));
    app('router')->getRoutes()->refreshNameLookups();

    return collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'fixture-partner.'))
        ->keyBy(fn (RoutingRoute $route): string => (string) $route->getName())
        ->all();
}

it('loads the partner route file of each enabled module that declares one', function () {
    $routes = fixturePartnerRoutes();

    expect(array_keys($routes))->toEqualCanonicalizing(['fixture-partner.fixture.till', 'fixture-partner.fixture.spare'])
        ->and($routes['fixture-partner.fixture.till']->uri())->toBe('fixture-partner/fixture-till')
        ->and($routes['fixture-partner.fixture.till']->gatherMiddleware())->toContain(EnsureModuleEnabled::class.':Till')
        ->and($routes['fixture-partner.fixture.spare']->gatherMiddleware())->toContain(EnsureModuleEnabled::class.':Spare');
});

it('skips disabled modules', function () {
    $this->registry->disable('Spare', User::factory()->create());

    expect(array_keys(fixturePartnerRoutes()))->toBe(['fixture-partner.fixture.till']);
});

it('does not load partner route files on the main site', function () {
    $provider = app()->getProvider(ModulesServiceProvider::class);
    expect($provider)->toBeInstanceOf(ModulesServiceProvider::class);
    $provider->bootModules($this->registry);
    app('router')->getRoutes()->refreshNameLookups();

    expect(Route::has('fixture.plain'))->toBeTrue()
        ->and(Route::has('fixture.till'))->toBeFalse()
        ->and(collect(app('router')->getRoutes()->getRoutes())->contains(fn (RoutingRoute $route): bool => $route->uri() === 'fixture-till'))->toBeFalse();
});

it('holds only the partner document, bank account, brand logo, location import and export, and agreement routes as module routes in the partner panel', function () {
    $moduleRoutes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'filament.partner.'))
        ->filter(fn (RoutingRoute $route): bool => collect($route->gatherMiddleware())->contains(fn ($m): bool => is_string($m) && str_starts_with($m, EnsureModuleEnabled::class)))
        ->map(fn (RoutingRoute $route): string => (string) $route->getName())
        ->values()
        ->all();

    expect($moduleRoutes)->toEqualCanonicalizing(['filament.partner.partners.documents.store', 'filament.partner.partners.documents.show',
        'filament.partner.partners.bank.store', 'filament.partner.partners.bank.letter', 'filament.partner.partners.brands.logo',
        'filament.partner.partners.locations.import', 'filament.partner.partners.locations.import.map', 'filament.partner.partners.locations.import.save',
        'filament.partner.partners.locations.import.discard', 'filament.partner.partners.locations.export',
        'filament.partner.partners.agreements.sign', 'filament.partner.partners.agreements.pdf',
        // The member preview of a deal in the builder (M5 S5.13).
        'filament.partner.offers.preview']);
});
