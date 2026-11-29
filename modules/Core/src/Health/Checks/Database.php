<?php

declare(strict_types=1);

namespace Modules\Core\Health\Checks;

use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;

/**
 * The database answers, and its size is under 80% of core.health.db_size_warn_gb.
 */
final readonly class Database implements HealthCheck
{
    public const int WARN_PERCENT = 80;

    private const int GB = 1024 * 1024 * 1024;

    public function __construct(private ConnectionResolverInterface $db) {}

    public function name(): string
    {
        return 'database';
    }

    public function run(): HealthResult
    {
        $connection = $this->db->connection();
        $connection->select('select 1');

        if (! $connection instanceof Connection || $connection->getDriverName() !== 'pgsql') {
            return HealthResult::ok('core.health.messages.database_ok', ['size_gb' => null]);
        }

        $row = $connection->selectOne('select pg_database_size(current_database()) as size');
        $size = is_object($row) && is_numeric($row->size ?? null) ? (int) $row->size : 0;

        return $this->forSize($size);
    }

    public function forSize(int $bytes): HealthResult
    {
        $limit = setting('core.health.db_size_warn_gb');
        $limit = is_int($limit) && $limit > 0 ? $limit : 50;
        $metrics = ['size_gb' => round($bytes / self::GB, 2), 'limit_gb' => $limit];

        return $bytes > $limit * self::GB * self::WARN_PERCENT / 100
            ? HealthResult::warning('core.health.messages.database_large', $metrics)
            : HealthResult::ok('core.health.messages.database_ok', $metrics);
    }
}
