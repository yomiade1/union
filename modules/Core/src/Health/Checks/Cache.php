<?php

declare(strict_types=1);

namespace Modules\Core\Health\Checks;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;
use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;

/**
 * The cache store keeps and returns a value.
 */
final readonly class Cache implements HealthCheck
{
    public function __construct(private Repository $cache) {}

    public function name(): string
    {
        return 'cache';
    }

    public function run(): HealthResult
    {
        $key = 'core:health:probe:'.Str::random(8);
        $value = Str::random(16);

        $this->cache->put($key, $value, 60);
        $read = $this->cache->get($key);
        $this->cache->forget($key);

        return $read === $value
            ? HealthResult::ok('core.health.messages.cache_ok')
            : HealthResult::failed('core.health.messages.cache_failed');
    }
}
