<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

/**
 * A partner that needs two people was approved once (S5.05,
 * partners.review.second_needed): sent to the other staff who decide reviews.
 */
final class SecondApprovalNeeded extends ReviewNotice
{
    protected function key(): string
    {
        return 'second_needed';
    }
}
