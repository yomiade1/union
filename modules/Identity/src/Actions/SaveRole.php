<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Audit\IdentityAuditAction;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Reauthentication;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates or changes a platform role (identity.roles.manage, recent password
 * check). The Owner role always holds every permission and cannot be changed.
 * Nobody can put a permission they lack into a role.
 */
final readonly class SaveRole
{
    public function __construct(
        private Audit $audit,
        private Reauthentication $reauthentication,
        private ConnectionResolverInterface $db,
        private PermissionRegistrar $permissions,
    ) {}

    /**
     * @param  list<string>  $permissions  permission names
     *
     * @throws AuthorizationException
     * @throws ValidationException when the name is taken or a permission is unknown
     */
    public function handle(User $actor, ?Role $role, string $name, array $permissions): Role
    {
        if (! $actor->can('identity.roles.manage')) {
            throw new AuthorizationException(__('identity.errors.not_allowed'));
        }
        $this->reauthentication->ensureRecent();

        $name = trim($name);
        if ($role?->name === Roles::OWNER || mb_strtolower($name) === mb_strtolower(Roles::OWNER)) {
            throw new AuthorizationException(__('identity.roles.owner_locked'));
        }

        $taken = Role::query()->where('guard_name', Roles::GUARD)->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($role !== null, fn ($query) => $query->whereKeyNot($role?->getKey()))->exists();
        if ($name === '' || $taken) {
            throw ValidationException::withMessages(['name' => __('identity.roles.name_taken')]);
        }

        $permissions = array_values(array_unique($permissions));
        sort($permissions);
        $models = Permission::query()->where('guard_name', Roles::GUARD)->whereIn('name', $permissions)->get();
        if ($models->count() !== count($permissions)) {
            throw ValidationException::withMessages(['permissions' => __('identity.roles.unknown_permission')]);
        }
        foreach ($permissions as $permission) {
            if (! $actor->can($permission)) {
                throw new AuthorizationException(__('identity.errors.cannot_grant'));
            }
        }

        $before = $role === null ? [] : [
            'name' => $role->name,
            'permissions' => $role->permissions()->pluck('name')->sort()->values()->all(),
        ];

        $saved = $this->db->connection()->transaction(function () use ($actor, $role, $name, $models, $permissions, $before): Role {
            $saved = $role ?? new Role(['guard_name' => Roles::GUARD]);
            $saved->forceFill(['name' => $name, 'guard_name' => Roles::GUARD])->save();
            $saved->syncPermissions($models);

            $this->audit->by($actor)->record(
                $role === null ? IdentityAuditAction::ROLE_CREATED : IdentityAuditAction::ROLE_UPDATED,
                $saved,
                $before,
                ['name' => $name, 'permissions' => $permissions],
            );

            return $saved;
        });

        $this->permissions->forgetCachedPermissions();

        return $saved;
    }
}
