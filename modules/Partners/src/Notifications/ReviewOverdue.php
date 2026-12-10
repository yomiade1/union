<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

/**
 * A round went past its due time; sent once to staff who assign reviews (S5.03, partners.review.overdue).
 */
final class ReviewOverdue extends ReviewNotice
{
    protected function key(): string
    {
        return 'review_overdue';
    }
}
