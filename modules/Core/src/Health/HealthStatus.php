<?php

declare(strict_types=1);

namespace Modules\Core\Health;

enum HealthStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Failed = 'failed';

    public function rank(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Warning => 1,
            self::Failed => 2,
        };
    }

    /**
     * @param  iterable<HealthStatus>  $statuses
     */
    public static function worst(iterable $statuses): self
    {
        $worst = self::Ok;
        foreach ($statuses as $status) {
            if ($status->rank() > $worst->rank()) {
                $worst = $status;
            }
        }

        return $worst;
    }
}
