<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * What a person can agree to (SECURITY §5, MESSAGING §7): three kinds of
 * messages and the processing of a payslip photo.
 */
enum ConsentPurpose: string
{
    case Deals = 'deals';
    case UnionNews = 'union_news';
    case Programmes = 'programmes';
    case Payslip = 'payslip';
}
