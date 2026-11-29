<?php

declare(strict_types=1);

namespace Modules\Identity\Policies;

use Modules\Identity\Models\User;

final class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('identity.staff.view');
    }

    public function view(User $actor, User $user): bool
    {
        return $actor->can('identity.staff.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('identity.staff.manage');
    }

    public function update(User $actor, User $user): bool
    {
        return $actor->can('identity.staff.manage');
    }

    public function suspend(User $actor, User $user): bool
    {
        return $actor->can('identity.staff.manage') && ! $actor->is($user);
    }

    public function delete(User $actor, User $user): bool
    {
        return false;
    }
}
