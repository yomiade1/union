<?php

declare(strict_types=1);

namespace Modules\Members\Policies;

use Modules\Identity\Models\User;
use Modules\Members\Models\Dependant;
use Modules\Members\Support\MemberAccess;

/**
 * Only the member who added a family member may remove them (S3.18). Nobody
 * else, staff included, acts on a family member through the member app.
 */
final class DependantPolicy
{
    public function remove(User $user, Dependant $dependant): bool
    {
        $member = MemberAccess::member($user);

        return $member !== null && $dependant->member_id === $member->id;
    }
}
