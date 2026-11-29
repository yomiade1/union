<?php

declare(strict_types=1);

namespace Modules\Core\Health\Checks;

use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;
use Modules\Core\Jobs\QueueHeartbeat as Job;

/**
 * Every queue must have run its heartbeat job in the last few minutes.
 */
final readonly class QueueHeartbeat implements HealthCheck
{
    public function __construct(private Heartbeat $heartbeat) {}

    public function name(): string
    {
        return 'queue_heartbeat';
    }

    public function run(): HealthResult
    {
        $stale = [];
        foreach (Job::QUEUES as $queue) {
            if ($this->heartbeat->stale($this->heartbeat->age(Job::KEY_PREFIX.$queue))) {
                $stale[] = $queue;
            }
        }

        return $stale === []
            ? HealthResult::ok('core.health.messages.queues_ok', ['queues' => count(Job::QUEUES)])
            : HealthResult::failed('core.health.messages.queues_stale', ['queues' => implode(', ', $stale)]);
    }
}
