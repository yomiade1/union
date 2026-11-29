<?php

declare(strict_types=1);

use App\Models\User;
use App\Providers\ModulesServiceProvider;
use App\Support\Modules\ModuleInUse;
use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Database\ConnectionResolverInterface;

beforeEach(function () {
    $this->registry = new ModuleRegistry(
        new ModuleLoader(base_path('tests/Fixtures/modules/valid')),
        app(ConnectionResolverInterface::class),
    );
    app()->instance(ModuleRegistry::class, $this->registry);

    $provider = app()->getProvider(ModulesServiceProvider::class);
    expect($provider)->toBeInstanceOf(ModulesServiceProvider::class);
    $provider->bootModules($this->registry);

    $this->actor = User::factory()->create();
});

it('hides the web routes of a disabled module', function () {
    $this->get('/fixture-blog')->assertOk();

    $this->registry->disable('Blog', $this->actor);

    expect($this->registry->isEnabled('Blog'))->toBeFalse();
    $this->get('/fixture-blog')->assertNotFound();
    $this->assertDatabaseHas('modules', ['name' => 'Blog', 'enabled' => false]);
});

it('cannot disable Core', function () {
    $registry = new ModuleRegistry(new ModuleLoader(base_path('modules')), app(ConnectionResolverInterface::class));

    expect(fn () => $registry->disable('Core', $this->actor))->toThrow(ModuleInUse::class, 'Core');
    expect($registry->isEnabled('Core'))->toBeTrue();
});

it('cannot disable a module that an enabled module requires', function () {
    expect(fn () => $this->registry->disable('Ledger', $this->actor))->toThrow(ModuleInUse::class, 'Accounts');
    expect($this->registry->isEnabled('Ledger'))->toBeTrue();
});

it('allows disabling a required module once its dependents are disabled', function () {
    $this->registry->disable('Accounts', $this->actor);
    $this->registry->disable('Ledger', $this->actor);

    expect($this->registry->isEnabled('Ledger'))->toBeFalse();
});

it('restores the route when the module is enabled again', function () {
    $this->registry->disable('Blog', $this->actor);
    $this->get('/fixture-blog')->assertNotFound();

    $this->registry->enable('Blog', $this->actor);

    expect($this->registry->isEnabled('Blog'))->toBeTrue();
    $this->get('/fixture-blog')->assertOk();
});
