<?php

declare(strict_types=1);

namespace Modules\Core\Health\Checks;

use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;
use Modules\Core\Jobs\SchedulerHeartbeat as Job;

final readonly class SchedulerHeartbeat implements HealthCheck
{
    public function __construct(private Heartbeat $heartbeat) {}

    public function name(): string
    {
        return 'scheduler_heartbeat';
    }

    public function run(): HealthResult
    {
        $age = $this->heartbeat->age(Job::KEY);

        if ($age === null) {
            return HealthResult::failed('core.health.messages.scheduler_never');
        }

        return $this->heartbeat->stale($age)
            ? HealthResult::failed('core.health.messages.scheduler_stale', ['minutes' => intdiv($age, 60)])
            : HealthResult::ok('core.health.messages.scheduler_ok', ['seconds' => $age]);
    }
}
