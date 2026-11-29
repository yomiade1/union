<?php

declare(strict_types=1);

use App\Support\Modules\ModuleInUse;
use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Database\ConnectionResolverInterface;
use Modules\Identity\Models\User;

it('registers the Messaging module', function () {
    $registry = app(ModuleRegistry::class);

    expect($registry->has('Messaging'))->toBeTrue()
        ->and($registry->get('Messaging')->key())->toBe('messaging')
        ->and($registry->get('Messaging')->requires)->toBe(['Core']);
});

it('cannot be disabled', function () {
    $registry = new ModuleRegistry(new ModuleLoader(base_path('modules')), app(ConnectionResolverInterface::class));

    expect(fn () => $registry->disable('Messaging', User::factory()->create()))->toThrow(ModuleInUse::class, 'Messaging');
    expect($registry->isEnabled('Messaging'))->toBeTrue();
});
