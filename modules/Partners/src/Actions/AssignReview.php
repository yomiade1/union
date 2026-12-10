<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Notifications\ReviewAssigned;
use Modules\Partners\Reviews\ReviewAssigner;

/**
 * Gives a review round to a reviewer (S5.03): staff with partners.reviews.assign
 * (handle), or the system's round robin (assign). The reviewer must be active
 * staff holding partners.applications.review, and the round open. Sets
 * reviewer_id and assigned_at, audits partners.review.assigned (review, user)
 * and tells the reviewer (ReviewAssigned).
 */
final readonly class AssignReview
{
    public const string PERMISSION = 'partners.reviews.assign';

    public function __construct(private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, PartnerReview $review, User $reviewer): void
    {
        if (! PlatformPermission::check($actor, self::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->assign($review, $reviewer, $actor);
    }

    /**
     * @throws ValidationException
     */
    public function assign(PartnerReview $review, User $reviewer, User|string $by): void
    {
        if ($reviewer->type !== UserType::Staff || $reviewer->status !== UserStatus::Active
            || ! PlatformPermission::check($reviewer, ReviewAssigner::REVIEW)) {
            throw ValidationException::withMessages(['reviewer' => __('partners.admin.reviews.errors.not_reviewer')]);
        }
        if (! $review->isOpen()) {
            throw ValidationException::withMessages(['reviewer' => __('partners.admin.reviews.errors.closed')]);
        }

        $review->forceFill(['reviewer_id' => $reviewer->id, 'assigned_at' => Carbon::now()])->save();
        $this->audit->by($by)->record(PartnersAuditAction::REVIEW_ASSIGNED, $review, meta: [
            'review' => $review->ulid,
            'user' => $reviewer->ulid,
        ]);

        $partner = $review->partner;
        if ($partner !== null) {
            $reviewer->notify(new ReviewAssigned($review->ulid, $partner->trading_name, $partner->type?->label() ?? '', $review->sla_due_at->toIso8601String()));
        }
    }
}
