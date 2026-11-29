<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * A member record's status (ADR-030). Retired members keep access while the
 * union's `members.retired_access` allows it.
 */
enum MemberStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Lapsed = 'lapsed';
    case Retired = 'retired';
}
