<?php

declare(strict_types=1);

use App\Support\Modules\ModuleRegistry;

it('registers the Orgs module', function () {
    $registry = app(ModuleRegistry::class);

    expect($registry->has('Orgs'))->toBeTrue()
        ->and($registry->get('Orgs')->key())->toBe('orgs');
});
