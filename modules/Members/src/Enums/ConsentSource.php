<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * Where a consent was given or withdrawn.
 */
enum ConsentSource: string
{
    case Joining = 'joining';
    case Settings = 'settings';
    case Payslip = 'payslip';
}
