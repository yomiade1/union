<?php

declare(strict_types=1);

namespace Modules\Partners\Health;

use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;
use Modules\Partners\Checks\CheckManager;

/**
 * Business checks on System → Health (S4.14, ADR-040). A warning while the
 * fake driver runs in production (partners upload documents instead);
 * otherwise the driver's own health, kept for 10 minutes.
 */
final readonly class IdentityChecksHealth implements HealthCheck
{
    public const string CACHE_KEY = 'partners:checks:health';

    public const int CACHE_SECONDS = 600;

    public function __construct(
        private CheckManager $checks,
        private Cache $cache,
    ) {}

    public function name(): string
    {
        return 'identity_checks';
    }

    public function run(): HealthResult
    {
        $driver = $this->checks->driver();
        if ($driver->name() === 'fake' && app()->isProduction()) {
            return HealthResult::warning('partners.health.checks.not_set_up');
        }

        $stored = $this->cache->get(self::CACHE_KEY);
        if (is_array($stored) && ($stored['driver'] ?? null) === $driver->name() && is_array($stored['result'] ?? null)) {
            /** @var array{status: string, message: string, metrics: array<string, scalar|null>} $data */
            $data = $stored['result'];

            return HealthResult::fromArray($data);
        }

        $result = $driver->health();
        $this->cache->put(self::CACHE_KEY, ['driver' => $driver->name(), 'result' => $result->toArray()], self::CACHE_SECONDS);

        return $result;
    }
}
