<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditAction;
use Modules\Core\Errors\SystemError;
use Modules\Identity\Models\User;

/**
 * Marks an error group resolved (core.health.view). It re-opens by itself when the error happens again.
 */
final readonly class ResolveSystemError
{
    public function __construct(private Audit $audit, private ConnectionResolverInterface $db) {}

    public function handle(User $actor, SystemError $error): void
    {
        if (! $actor->can('core.health.view')) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if ($error->isResolved()) {
            return;
        }

        $this->db->connection()->transaction(function () use ($actor, $error): void {
            $now = Carbon::now();
            SystemError::query()->whereKey($error->id)->update(['resolved_at' => $now]);
            $this->audit->by($actor)->recordFor(AuditAction::SYSTEM_ERROR_RESOLVED, 'system_error', (string) $error->id, ['resolved' => false], ['resolved' => true], ['count' => $error->count]);
        });

        $error->refresh();
    }
}
