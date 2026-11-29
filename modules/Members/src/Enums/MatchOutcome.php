<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * What the matcher decides: approve at once, send to the union's approvals
 * queue, or reject. Also the values of the matching rule settings.
 */
enum MatchOutcome: string
{
    case Approve = 'approve';
    case Review = 'review';
    case Reject = 'reject';
}
