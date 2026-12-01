<?php

declare(strict_types=1);

namespace Modules\Members\Policies;

use Modules\Identity\Models\User;
use Modules\Members\Models\MemberList;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;

/**
 * Member lists are managed by people with members.lists.manage at the list's
 * organisation (or above it).
 */
final class MemberListPolicy
{
    public const string MANAGE = 'members.lists.manage';

    public function manage(User $user, MemberList $list): bool
    {
        $organisation = $list->organisation;

        return $organisation instanceof Organisation && OrgAccess::allows($user, self::MANAGE, $organisation);
    }
}
