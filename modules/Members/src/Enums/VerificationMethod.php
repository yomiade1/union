<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * How a member was last confirmed.
 */
enum VerificationMethod: string
{
    case ListMatch = 'list_match';
    case Payslip = 'payslip';
    case Recheck = 'recheck';
    case Manual = 'manual';
}
