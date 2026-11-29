<?php

declare(strict_types=1);

namespace Modules\Core\Health\Checks;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;

/**
 * Jobs that failed in the last 24 hours: any is a warning, over 50 failed.
 */
final readonly class FailedJobs implements HealthCheck
{
    public const int FAIL_ABOVE = 50;

    public function __construct(private ConnectionResolverInterface $db) {}

    public function name(): string
    {
        return 'failed_jobs';
    }

    public function run(): HealthResult
    {
        $count = $this->db->connection()->table('failed_jobs')->where('failed_at', '>=', Carbon::now()->subDay())->count();
        $metrics = ['count' => $count];

        return match (true) {
            $count > self::FAIL_ABOVE => HealthResult::failed('core.health.messages.failed_jobs', $metrics),
            $count > 0 => HealthResult::warning('core.health.messages.failed_jobs', $metrics),
            default => HealthResult::ok('core.health.messages.failed_jobs_none'),
        };
    }
}
