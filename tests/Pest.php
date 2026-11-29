<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

/*
 * The project's own namespaces map to the project's own folders only. A package
 * installed from git source can ship a folder under the same root namespace
 * (laravel/pint registers vendor/laravel/pint/app as App\), which the arch tests
 * would otherwise scan as project code. Dist installs never have those folders.
 */
(static function (ClassLoader $loader): void {
    $prefixes = $loader->getPrefixesPsr4();

    foreach (['App\\', 'Modules\\'] as $prefix) {
        if (! array_key_exists($prefix, $prefixes)) {
            continue;
        }

        $loader->setPsr4($prefix, array_values(array_filter(
            $prefixes[$prefix],
            static fn (string $directory): bool => ! str_contains(
                str_replace('\\', '/', (string) (realpath($directory) ?: $directory)),
                '/vendor/',
            ),
        )));
    }
})(require __DIR__.'/../vendor/autoload.php');

pest()->extend(TestCase::class)->use(LazilyRefreshDatabase::class)->in('Feature', '../modules/*/tests/Feature');
pest()->extend(TestCase::class)->in('Unit', '../modules/*/tests/Unit');
