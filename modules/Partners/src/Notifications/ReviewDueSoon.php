<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

/**
 * A round assigned to this reviewer is due within partners.review.warn_hours (S5.03, partners.review.due_soon).
 */
final class ReviewDueSoon extends ReviewNotice
{
    protected function key(): string
    {
        return 'review_due_soon';
    }
}
