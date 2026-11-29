<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Str;
use Modules\Core\Audit\Audit;
use Modules\Identity\Audit\IdentityAuditAction;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

/**
 * Suspends a user: they cannot sign in, their database sessions are deleted and
 * their remember-me token is replaced. With sessions in Valkey, the panel's
 * access check (status active) refuses their next request.
 */
final readonly class SuspendUser
{
    public function __construct(
        private Audit $audit,
        private ConnectionResolverInterface $db,
        private Config $config,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, User $user): void
    {
        if (! $actor->can('identity.staff.manage') || $actor->is($user)) {
            throw new AuthorizationException(__('identity.errors.not_allowed'));
        }

        $connection = $this->db->connection();
        $before = $user->status->value;

        $connection->transaction(function () use ($connection, $actor, $user, $before): void {
            $user->forceFill(['status' => UserStatus::Suspended])->setRememberToken(Str::random(60));
            $user->save();

            $connection->table((string) $this->config->get('session.table', 'sessions'))->where('user_id', $user->id)->delete();

            $this->audit->by($actor)->record(IdentityAuditAction::USER_SUSPENDED, $user,
                ['status' => $before],
                ['status' => UserStatus::Suspended->value],
            );
        });
    }
}
