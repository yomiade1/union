<?php

declare(strict_types=1);

namespace Modules\Partners\Reviews;

use App\Support\Permissions\PlatformPermission;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\AssignReview;
use Modules\Partners\Models\PartnerReview;

/**
 * Who may work on a review round (S5.04): staff holding
 * partners.applications.review, on an unassigned round (they take it) or their
 * own; staff who also hold partners.reviews.assign on any round.
 */
final class ReviewAccess
{
    public static function mayWork(User $user, PartnerReview $review): bool
    {
        if (! PlatformPermission::check($user, ReviewAssigner::REVIEW)) {
            return false;
        }

        return $review->reviewer_id === null || $review->reviewer_id === $user->id
            || PlatformPermission::check($user, AssignReview::PERMISSION);
    }
}
