<?php

declare(strict_types=1);

namespace Tests;

use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleRegistry;
use App\Support\Settings\SettingsRegistry;
use App\Support\Settings\SettingsRepository;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Model::shouldBeStrict();
    }

    /**
     * Runs $fn and fails if it runs more than $max queries. The failure lists every query.
     */
    protected function assertQueryCountBelow(int $max, Closure $fn): void
    {
        $queries = [];
        $listening = true;
        DB::listen(function (QueryExecuted $query) use (&$queries, &$listening): void {
            if ($listening) {
                $queries[] = $query->sql;
            }
        });

        try {
            $fn();
        } finally {
            $listening = false;
        }

        $this->assertLessThanOrEqual(
            $max,
            count($queries),
            sprintf("Expected at most %d queries, ran %d:\n%s", $max, count($queries), implode("\n", $queries)),
        );
    }

    /**
     * Reads setting definitions from the fixture modules in tests/Fixtures/modules/{$set} instead of the real modules.
     */
    protected function useSettingsModules(string $set): SettingsRegistry
    {
        $registry = new SettingsRegistry(new ModuleRegistry(
            new ModuleLoader(base_path("tests/Fixtures/modules/{$set}")),
            $this->app->make('db'),
        ));

        $this->app->instance(SettingsRegistry::class, $registry);
        $this->app->forgetInstance(SettingsRepository::class);

        return $registry;
    }
}
