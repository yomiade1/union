<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\ConnectionResolverInterface;
use Modules\Core\Audit\Audit;

/**
 * Walks the audit log in id order and recomputes every hash. The first row may
 * point at a purged row, so only its own hash is checked.
 */
final class AuditVerifyCommand extends Command
{
    private const int CHUNK = 1000;

    protected $signature = 'audit:verify';

    protected $description = 'Check the audit log hash chain';

    public function handle(ConnectionResolverInterface $db): int
    {
        $count = 0;
        $previous = null;

        foreach ($db->connection()->table('audit_logs')->lazyById(self::CHUNK) as $row) {
            /** @var array<string, mixed> $values */
            $values = (array) $row;
            $linked = $previous === null || $values['prev_hash'] === $previous;

            if (! $linked || $values['hash'] !== Audit::hashFor($values)) {
                $this->line('Broken at id '.(is_int($values['id']) ? $values['id'] : '?'));

                return self::FAILURE;
            }

            $previous = $values['hash'];
            $count++;
        }

        $this->line("OK {$count} rows");

        return self::SUCCESS;
    }
}
