<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Audit\IdentityAuditAction;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Models\User;
use Modules\Identity\Support\PermissionLabels;
use Modules\Identity\Support\Reauthentication;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates or changes a role (identity.roles.manage, recent password check). The
 * Owner role always holds every permission and cannot be changed. Nobody can put
 * a permission they lack into a role. What a role is used for (context) is set
 * when it is made and never changes; an organisation role holds only the
 * manifests' org_permissions (ADR-028), a partner role only their
 * partner_permissions (ADR-038).
 */
final readonly class SaveRole
{
    public function __construct(
        private Audit $audit,
        private Reauthentication $reauthentication,
        private ConnectionResolverInterface $db,
        private PermissionRegistrar $permissions,
        private PermissionLabels $labels,
    ) {}

    /**
     * @param  list<string>  $permissions  permission names
     * @param  RoleContext  $context  for a new role only; an existing role keeps its own
     *
     * @throws AuthorizationException
     * @throws ValidationException when the name is taken, a permission is unknown or not for the context
     */
    public function handle(User $actor, ?Role $role, string $name, array $permissions, RoleContext $context = RoleContext::Platform): Role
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
        $context = $role === null ? $context : RoleContext::of($role);
        if (array_diff($permissions, $this->labels->allowed($context)) !== []) {
            throw ValidationException::withMessages(['permissions' => __($context === RoleContext::Partner ? 'identity.roles.not_for_partner' : 'identity.roles.not_for_context')]);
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

        $saved = $this->db->connection()->transaction(function () use ($actor, $role, $name, $models, $permissions, $before, $context): Role {
            $saved = $role ?? new Role(['guard_name' => Roles::GUARD]);
            $saved->forceFill(['name' => $name, 'guard_name' => Roles::GUARD, 'context' => $context->value])->save();
            $saved->syncPermissions($models);

            $this->audit->by($actor)->record(
                $role === null ? IdentityAuditAction::ROLE_CREATED : IdentityAuditAction::ROLE_UPDATED,
                $saved,
                $before,
                ['name' => $name, 'permissions' => $permissions, 'context' => $context->value],
            );

            return $saved;
        });

        $this->permissions->forgetCachedPermissions();

        return $saved;
    }
}
