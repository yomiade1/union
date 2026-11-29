<?php

declare(strict_types=1);

namespace Modules\Identity\Policies;

use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Role;

/**
 * Roles are edited with identity.roles.manage. The Owner role always holds every
 * permission, so it cannot be edited or deleted.
 */
final class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('identity.roles.manage');
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->can('identity.roles.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->can('identity.roles.manage');
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->can('identity.roles.manage') && $role->name !== Roles::OWNER;
    }

    public function delete(User $actor, Role $role): bool
    {
        return $actor->can('identity.roles.manage') && $role->name !== Roles::OWNER;
    }
}
