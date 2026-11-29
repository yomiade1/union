<?php

declare(strict_types=1);

use App\Support\Modules\ModuleRegistry;

it('registers the Identity module', function () {
    $registry = app(ModuleRegistry::class);

    expect($registry->has('Identity'))->toBeTrue()
        ->and($registry->get('Identity')->key())->toBe('identity');
});
