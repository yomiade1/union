<?php

declare(strict_types=1);

use App\Support\Modules\InvalidManifest;
use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Schema\Builder;

/**
 * A database with no modules table, as on a fresh install.
 */
function freshInstallDatabase(): ConnectionResolverInterface
{
    $schema = Mockery::mock(Builder::class);
    $schema->shouldReceive('hasTable')->with('modules')->andReturnFalse();

    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getSchemaBuilder')->andReturn($schema);

    $resolver = Mockery::mock(ConnectionResolverInterface::class);
    $resolver->shouldReceive('connection')->andReturn($connection);

    return $resolver;
}

function fixtureRegistry(string $set): ModuleRegistry
{
    return new ModuleRegistry(new ModuleLoader(base_path("tests/Fixtures/modules/{$set}")), freshInstallDatabase());
}

it('sorts modules by their dependencies', function () {
    $names = array_keys(fixtureRegistry('valid')->all());

    expect($names)->toHaveCount(3)
        ->and(array_search('Ledger', $names, true))->toBeLessThan(array_search('Accounts', $names, true));
});

it('detects a dependency cycle', function () {
    expect(fn () => fixtureRegistry('cycle')->all())
        ->toThrow(InvalidManifest::class, 'cycle');
});

it('detects a missing dependency', function () {
    expect(fn () => fixtureRegistry('missing')->all())
        ->toThrow(InvalidManifest::class, 'Ghost');
});

it('treats every module as enabled on a fresh install', function () {
    $registry = fixtureRegistry('valid');

    expect(array_keys($registry->enabled()))->toBe(array_keys($registry->all()))
        ->and($registry->isEnabled('Blog'))->toBeTrue();
});
