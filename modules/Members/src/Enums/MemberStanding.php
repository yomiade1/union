<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * What a person may do in the member app, read only through
 * Modules\Members\Support\MemberAccess::standing(). `Family` (S3.18): a person a
 * confirmed member added, with no record of their own (or a rejected one).
 */
enum MemberStanding: string
{
    case None = 'none';
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Verified = 'verified';
    case Lapsed = 'lapsed';
    case Family = 'family';
}
