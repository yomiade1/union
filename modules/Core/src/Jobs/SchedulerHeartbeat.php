<?php

declare(strict_types=1);

namespace Modules\Core\Jobs;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;

/**
 * Runs in the scheduler itself (not queued) every minute, so the health page can
 * tell that the scheduler is running.
 */
final class SchedulerHeartbeat
{
    public const string KEY = 'core:hb:scheduler';

    public function handle(Repository $cache): void
    {
        $cache->forever(self::KEY, Carbon::now()->getTimestamp());
    }
}
