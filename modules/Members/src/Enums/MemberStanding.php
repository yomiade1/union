<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * What a person may do in the member app, read only through
 * Modules\Members\Support\MemberAccess::standing(). `Family` arrives with S3.18.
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
