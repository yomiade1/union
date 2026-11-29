<?php

declare(strict_types=1);

namespace Modules\Core\Health\Checks;

use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;

/**
 * Horizon is running (a master supervisor is registered) and not paused.
 */
final readonly class Horizon implements HealthCheck
{
    public function __construct(private MasterSupervisorRepository $masters) {}

    public function name(): string
    {
        return 'horizon';
    }

    public function run(): HealthResult
    {
        $masters = $this->masters->all();
        if ($masters === []) {
            return HealthResult::failed('core.health.messages.horizon_inactive');
        }

        $paused = 0;
        foreach ($masters as $master) {
            if (is_object($master) && ($master->status ?? null) === 'paused') {
                $paused++;
            }
        }

        return $paused > 0
            ? HealthResult::warning('core.health.messages.horizon_paused', ['paused' => $paused])
            : HealthResult::ok('core.health.messages.horizon_ok', ['masters' => count($masters)]);
    }
}
