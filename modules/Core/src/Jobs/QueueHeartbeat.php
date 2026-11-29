<?php

declare(strict_types=1);

namespace Modules\Core\Jobs;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Dispatched every minute to each queue; a worker that picks it up records the
 * time, so the health page can tell which queues are being worked.
 */
final class QueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public const string KEY_PREFIX = 'core:hb:queue:';

    /** Every queue, highest priority first (docs/ARCHITECTURE.md §8). */
    public const array QUEUES = ['critical', 'default', 'messages', 'bulk'];

    public int $tries = 1;

    public function handle(Repository $cache): void
    {
        $cache->forever(self::KEY_PREFIX.($this->queue ?? 'default'), Carbon::now()->getTimestamp());
    }
}
