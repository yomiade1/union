<?php

declare(strict_types=1);

use App\Support\Modules\ModuleLoader;
use Illuminate\Support\Str;

it('loads module translations under the module key', function () {
    expect(__('core.module.label'))->toBe('Core');
});

it('reads the same manifests back from the cache', function () {
    $cache = storage_path('framework/testing/modules-'.Str::random(8).'.php');
    $loader = new ModuleLoader(base_path('tests/Fixtures/modules/valid'), $cache);

    expect($loader->writeCache())->toBe(3)
        ->and(is_file($cache))->toBeTrue()
        ->and($loader->load())->toEqual($loader->discover())
        ->and($loader->clearCache())->toBeTrue()
        ->and(is_file($cache))->toBeFalse();
});
