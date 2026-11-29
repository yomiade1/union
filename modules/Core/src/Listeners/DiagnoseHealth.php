<?php

declare(strict_types=1);

namespace Modules\Core\Listeners;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Modules\Core\Health\HealthRunner;
use Modules\Core\Health\HealthStatus;
use RuntimeException;

/**
 * /up runs the database and cache checks only, and answers 500 when one fails.
 */
final readonly class DiagnoseHealth
{
    public function __construct(private HealthRunner $runner) {}

    public function handle(DiagnosingHealth $event): void
    {
        foreach ($this->runner->run(HealthRunner::FAST) as $name => $result) {
            if ($result->status === HealthStatus::Failed) {
                throw new RuntimeException("Health check failed: {$name}.");
            }
        }
    }
}
