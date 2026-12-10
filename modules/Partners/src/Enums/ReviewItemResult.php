<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * A reviewer's answer on one checklist item (S5.01, ADR-046). No answer is null.
 */
enum ReviewItemResult: string
{
    case Pass = 'pass';
    case Fail = 'fail';
}
