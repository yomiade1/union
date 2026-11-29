<?php

declare(strict_types=1);

namespace Modules\Core\Health\Checks;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;

/**
 * Reads heartbeat times written by the heartbeat jobs.
 */
final readonly class Heartbeat
{
    /** A heartbeat older than this many seconds counts as stopped. */
    public const int MAX_AGE_SECONDS = 180;

    public function __construct(private Repository $cache) {}

    /**
     * Seconds since the heartbeat, or null when there is none.
     */
    public function age(string $key): ?int
    {
        $at = $this->cache->get($key);

        return is_int($at) || (is_string($at) && ctype_digit($at)) ? max(0, Carbon::now()->getTimestamp() - (int) $at) : null;
    }

    public function stale(?int $age): bool
    {
        return $age === null || $age > self::MAX_AGE_SECONDS;
    }
}
