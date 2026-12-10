<?php

declare(strict_types=1);

namespace Modules\Offers\Enums;

/**
 * The period a per-member limit counts over (S5.11): a day, a week (Monday to
 * Sunday in Lagos), a month, or ever.
 */
enum LimitPeriod: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Ever = 'ever';
}
