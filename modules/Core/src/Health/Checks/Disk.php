<?php

declare(strict_types=1);

namespace Modules\Core\Health\Checks;

use Closure;
use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;

/**
 * Free space on the storage volume: under 20% is a warning, under 10% failed.
 */
final readonly class Disk implements HealthCheck
{
    public const int WARN_PERCENT = 20;

    public const int FAIL_PERCENT = 10;

    /** @var Closure(string): array{0: float|false, 1: float|false} */
    private Closure $probe;

    /**
     * @param  (Closure(string): array{0: float|false, 1: float|false})|null  $probe  free and total bytes for a path
     */
    public function __construct(?Closure $probe = null, private ?string $path = null)
    {
        $this->probe = $probe ?? static fn (string $path): array => [@disk_free_space($path), @disk_total_space($path)];
    }

    public function name(): string
    {
        return 'disk';
    }

    public function run(): HealthResult
    {
        [$free, $total] = ($this->probe)($this->path ?? storage_path());
        if ($free === false || $total === false || $total <= 0) {
            return HealthResult::failed('core.health.messages.disk_unknown');
        }

        $percent = round($free / $total * 100, 1);
        $metrics = ['free_percent' => $percent, 'free_gb' => round($free / 1024 ** 3, 1)];

        return match (true) {
            $percent < self::FAIL_PERCENT => HealthResult::failed('core.health.messages.disk_low', $metrics),
            $percent < self::WARN_PERCENT => HealthResult::warning('core.health.messages.disk_low', $metrics),
            default => HealthResult::ok('core.health.messages.disk_ok', $metrics),
        };
    }
}
