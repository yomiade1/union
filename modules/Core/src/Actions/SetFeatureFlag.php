<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionResolverInterface;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditAction;
use Modules\Core\Flags\FeatureFlags;
use Modules\Identity\Models\User;

/**
 * Sets a feature flag's rule (core.flags.manage) and audits the change.
 */
final readonly class SetFeatureFlag
{
    public function __construct(
        private FeatureFlags $flags,
        private Audit $audit,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @param  string  $mode  default, on, off or users
     * @param  list<int>  $users  user ids, for the users mode
     */
    public function handle(User $actor, string $name, string $mode, array $users = []): void
    {
        if (! $actor->can('core.flags.manage')) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! in_array($mode, FeatureFlags::MODES, true)) {
            throw new InvalidArgumentException("Unknown flag mode [{$mode}].");
        }

        $rule = ['mode' => $mode, 'users' => $mode === 'users' ? array_values(array_unique(array_map(intval(...), $users))) : []];
        $before = $this->flags->rule($name);

        $this->db->connection()->transaction(function () use ($actor, $name, $rule, $before): void {
            $this->flags->store($name, $rule);
            $this->audit->by($actor)->recordFor(AuditAction::FLAG_UPDATED, 'feature_flag', $name, $before, $rule);
        });
    }
}
