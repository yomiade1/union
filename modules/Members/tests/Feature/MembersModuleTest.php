<?php

declare(strict_types=1);

use App\Support\Modules\ModuleRegistry;

it('registers the Members module', function () {
    $registry = app(ModuleRegistry::class);

    expect($registry->has('Members'))->toBeTrue()
        ->and($registry->get('Members')->key())->toBe('members');
});
