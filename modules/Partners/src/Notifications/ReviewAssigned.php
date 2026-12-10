<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

/**
 * A review round was given to this reviewer (S5.03, partners.review.assigned).
 */
final class ReviewAssigned extends ReviewNotice
{
    protected function key(): string
    {
        return 'review_assigned';
    }
}
