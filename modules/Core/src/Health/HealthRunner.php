<?php

declare(strict_types=1);

namespace Modules\Core\Health;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Carbon;
use Modules\Core\Health\Checks\Cache;
use Modules\Core\Health\Checks\Database;
use Modules\Core\Health\Checks\Disk;
use Modules\Core\Health\Checks\ErrorGroups;
use Modules\Core\Health\Checks\FailedJobs;
use Modules\Core\Health\Checks\Horizon;
use Modules\Core\Health\Checks\Mail;
use Modules\Core\Health\Checks\QueueHeartbeat;
use Modules\Core\Health\Checks\SchedulerHeartbeat;
use Throwable;

/**
 * Runs health checks: its own list, then every class a module tags
 * `health.checks` in the container. A check that throws counts as failed. The last full run is
 * kept for a minute so the dashboard widget does not run every check on each view.
 */
final readonly class HealthRunner
{
    /** @var list<class-string<HealthCheck>> */
    public const array CHECKS = [
        Database::class,
        Cache::class,
        QueueHeartbeat::class,
        SchedulerHeartbeat::class,
        Horizon::class,
        Disk::class,
        FailedJobs::class,
        ErrorGroups::class,
        Mail::class,
    ];

    /** The checks /up runs: fast, and fatal when they fail. */
    public const array FAST = [Database::class, Cache::class];

    /** The container tag modules use to add their own checks. */
    public const string TAG = 'health.checks';

    private const string CACHE_KEY = 'core:health:last';

    private const int CACHE_SECONDS = 60;

    public function __construct(private Container $container, private Repository $cache) {}

    /**
     * @param  list<class-string<HealthCheck>>|null  $only
     * @return array<string, HealthResult> by check name
     */
    public function run(?array $only = null): array
    {
        $results = [];
        foreach ($this->checks($only) as $check) {
            try {
                $results[$check->name()] = $check->run();
            } catch (Throwable $e) {
                report($e);
                $results[$check->name()] = HealthResult::failed('core.health.messages.check_error');
            }
        }

        if ($only === null) {
            $this->remember($results);
        }

        return $results;
    }

    /**
     * @param  list<class-string<HealthCheck>>|null  $only
     * @return list<HealthCheck>
     */
    private function checks(?array $only): array
    {
        $checks = array_map(fn (string $class): HealthCheck => $this->container->make($class), $only ?? self::CHECKS);
        if ($only === null) {
            foreach ($this->container->tagged(self::TAG) as $check) {
                if ($check instanceof HealthCheck) {
                    $checks[] = $check;
                }
            }
        }

        return $checks;
    }

    /**
     * The last full run if it is under a minute old, otherwise a new one.
     *
     * @return array{at: Carbon, results: array<string, HealthResult>}
     */
    public function latest(): array
    {
        try {
            $stored = $this->cache->get(self::CACHE_KEY);
            if (is_array($stored) && isset($stored['at'], $stored['results']) && is_int($stored['at']) && is_array($stored['results'])) {
                $results = [];
                foreach ($stored['results'] as $name => $data) {
                    $results[(string) $name] = HealthResult::fromArray($data);
                }

                return ['at' => Carbon::createFromTimestamp($stored['at']), 'results' => $results];
            }
        } catch (Throwable) {
            // A cache that cannot be read is itself reported by the cache check below.
        }

        return ['at' => Carbon::now(), 'results' => $this->run()];
    }

    /**
     * @param  array<string, HealthResult>  $results
     */
    public static function worst(array $results): HealthStatus
    {
        return HealthStatus::worst(array_map(fn (HealthResult $result): HealthStatus => $result->status, $results));
    }

    /**
     * @param  array<string, HealthResult>  $results
     */
    private function remember(array $results): void
    {
        try {
            $this->cache->put(self::CACHE_KEY, [
                'at' => Carbon::now()->getTimestamp(),
                'results' => array_map(fn (HealthResult $result): array => $result->toArray(), $results),
            ], self::CACHE_SECONDS);
        } catch (Throwable) {
            // Nothing to keep when the cache is down.
        }
    }
}
