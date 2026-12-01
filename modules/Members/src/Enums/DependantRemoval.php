<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * Why a family member's access ended (S3.18): the member removed them, they
 * proved their own membership, or the member stopped being confirmed.
 */
enum DependantRemoval: string
{
    case ByMember = 'by_member';
    case Joined = 'joined';
    case MemberEnded = 'member_ended';
}
