<?php

declare(strict_types=1);

namespace Modules\Core\Health;

/**
 * One check on System → Health. run() may throw; the runner reports that as failed.
 */
interface HealthCheck
{
    /** A short key, also the lang key suffix for the check's label (core.health.checks.<name>). */
    public function name(): string;

    public function run(): HealthResult;
}
