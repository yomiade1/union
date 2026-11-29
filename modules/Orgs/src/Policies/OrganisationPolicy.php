<?php

declare(strict_types=1);

namespace Modules\Orgs\Policies;

use Modules\Identity\Models\User;
use Modules\Orgs\Models\Organisation;

/**
 * Platform staff and the organisation tree (S2.09 adds organisation scope).
 */
final class OrganisationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('orgs.organisations.view');
    }

    public function view(User $user, Organisation $organisation): bool
    {
        return $user->can('orgs.organisations.view');
    }

    public function create(User $user): bool
    {
        return $user->can('orgs.organisations.manage');
    }

    public function update(User $user, Organisation $organisation): bool
    {
        return $user->can('orgs.organisations.manage');
    }

    public function changeStatus(User $user, Organisation $organisation): bool
    {
        return $user->can('orgs.organisations.manage');
    }

    public function delete(User $user, Organisation $organisation): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
