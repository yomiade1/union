<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionResolverInterface;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Audit\IdentityAuditAction;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Reauthentication;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Role;

/**
 * Replaces a staff user's platform roles. Needs identity.staff.manage and a recent
 * password check. Nobody can grant a role holding a permission they lack, and the
 * last active Owner keeps the Owner role.
 */
final readonly class AssignRole
{
    public function __construct(
        private Audit $audit,
        private Reauthentication $reauthentication,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @param  list<string>  $roles  role names
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException for an unknown role
     */
    public function handle(User $actor, User $user, array $roles): void
    {
        if (! $actor->can('identity.staff.manage')) {
            throw new AuthorizationException(__('identity.errors.not_allowed'));
        }
        $this->reauthentication->ensureRecent();

        $roles = array_values(array_unique($roles));
        // Platform roles only: an organisation role given here would hold no organisation.
        $models = Role::query()->with('permissions')->where('guard_name', Roles::GUARD)
            ->where('context', RoleContext::Platform->value)->whereIn('name', $roles)->get();
        if ($models->count() !== count($roles)) {
            throw new InvalidArgumentException('Unknown role in ['.implode(', ', $roles).'].');
        }

        foreach ($models as $role) {
            foreach ($role->permissions as $permission) {
                if (! $actor->can($permission->name)) {
                    throw new AuthorizationException(__('identity.errors.cannot_grant'));
                }
            }
        }

        $before = $user->getRoleNames()->sort()->values()->all();
        $after = collect($roles)->sort()->values()->all();

        if (in_array(Roles::OWNER, $before, true) && ! in_array(Roles::OWNER, $after, true) && $this->ownerCount() <= 1) {
            throw new AuthorizationException(__('identity.errors.last_owner'));
        }

        $this->db->connection()->transaction(function () use ($actor, $user, $models, $before, $after): void {
            $user->syncRoles($models);

            $this->audit->by($actor)->record(IdentityAuditAction::ROLES_ASSIGNED, $user, ['roles' => $before], ['roles' => $after]);
        });
    }

    private function ownerCount(): int
    {
        return User::role(Roles::OWNER)->count();
    }
}
