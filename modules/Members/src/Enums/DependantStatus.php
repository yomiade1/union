<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * A family member's row (S3.18): invited until that phone signs in, then active; removed ends it.
 */
enum DependantStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Removed = 'removed';

    /**
     * Rows that count against the limit and hold the phone.
     *
     * @return list<self>
     */
    public static function live(): array
    {
        return [self::Invited, self::Active];
    }
}
