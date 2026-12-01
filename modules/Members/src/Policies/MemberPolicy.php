<?php

declare(strict_types=1);

namespace Modules\Members\Policies;

use Modules\Identity\Models\User;
use Modules\Members\Models\Member;
use Modules\Orgs\Support\OrgAccess;

/**
 * A person sees their own member record; union and branch admins see the members
 * of their organisation and everything under it with `members.members.view`.
 */
final class MemberPolicy
{
    public const string VIEW = 'members.members.view';

    public function view(User $user, Member $member): bool
    {
        if ($member->user_id === $user->id) {
            return true;
        }

        $organisation = $member->organisation;

        return $organisation !== null && OrgAccess::allows($user, self::VIEW, $organisation);
    }
}
