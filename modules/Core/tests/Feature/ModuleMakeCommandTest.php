<?php

declare(strict_types=1);

use App\Support\Modules\ManifestValidator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->root = storage_path('framework/testing/module-make-'.Str::random(8));
    File::ensureDirectoryExists($this->root.'/modules');
    File::put($this->root.'/composer.json', json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('creates a module with a valid manifest', function () {
    $this->artisan('module:make', [
        'name' => 'Inventory',
        '--path' => $this->root.'/modules',
        '--composer' => $this->root.'/composer.json',
        '--no-dump' => true,
    ])->assertSuccessful();

    $module = $this->root.'/modules/Inventory';

    foreach ([
        'module.php',
        'src/InventoryServiceProvider.php',
        'database/migrations',
        'database/factories',
        'resources/views',
        'routes',
        'lang/en/inventory.php',
        'lang/pcm/inventory.php',
        'lang/ha/inventory.php',
        'lang/yo/inventory.php',
        'lang/ig/inventory.php',
        'tests/Unit',
        'tests/Feature/InventoryModuleTest.php',
    ] as $path) {
        expect(file_exists("{$module}/{$path}"))->toBeTrue("missing {$path}");
    }

    $raw = require "{$module}/module.php";
    expect($raw)->toBeArray();

    require_once "{$module}/src/InventoryServiceProvider.php";
    $manifest = (new ManifestValidator)->validate($raw, $module);

    expect($manifest->name)->toBe('Inventory')
        ->and($manifest->label)->toBe('inventory.module.label')
        ->and($manifest->version)->toBe('0.1.0')
        ->and(require "{$module}/lang/en/inventory.php")->toBeArray();

    $composer = json_decode((string) file_get_contents($this->root.'/composer.json'), true);
    expect($composer['autoload']['psr-4']['Modules\\Inventory\\'])->toBe('modules/Inventory/src/');
});

it('refuses to overwrite an existing module', function () {
    File::ensureDirectoryExists($this->root.'/modules/Inventory');

    $this->artisan('module:make', [
        'name' => 'Inventory',
        '--path' => $this->root.'/modules',
        '--composer' => $this->root.'/composer.json',
        '--no-dump' => true,
    ])->assertFailed();
});

it('refuses a name that is not StudlyCase', function () {
    $this->artisan('module:make', [
        'name' => 'inventory_items',
        '--path' => $this->root.'/modules',
        '--composer' => $this->root.'/composer.json',
        '--no-dump' => true,
    ])->assertFailed();
});
