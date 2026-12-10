<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Reviews\ReviewAssigner;

/**
 * A reviewer starts a review (S5.03): the named round when it is unassigned or
 * already theirs, or else the open round with the earliest due time and no
 * reviewer. Needs partners.applications.review. The round gets the reviewer
 * (assigned_at when new) and started_at; the partner goes to in_review.
 * Audited partners.review.started (review, user). Returns null when nothing waits.
 */
final readonly class TakeReview
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $reviewer, ?PartnerReview $review = null): ?PartnerReview
    {
        if (! PlatformPermission::check($reviewer, ReviewAssigner::REVIEW)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        return $this->db->transaction(function () use ($reviewer, $review): ?PartnerReview {
            $query = PartnerReview::query()->withoutGlobalScopes()->lockForUpdate();
            if ($review !== null) {
                $locked = $query->whereKey($review->id)->firstOrFail();
                if (! $locked->isOpen()) {
                    throw ValidationException::withMessages(['review' => __('partners.admin.reviews.errors.closed')]);
                }
                if ($locked->reviewer_id !== null && $locked->reviewer_id !== $reviewer->id) {
                    throw ValidationException::withMessages(['review' => __('partners.admin.reviews.errors.taken')]);
                }
            } else {
                $locked = $query->where('status', ReviewStatus::Open)->whereNull('reviewer_id')
                    ->orderBy('sla_due_at')->orderBy('id')->first();
                if ($locked === null) {
                    return null;
                }
            }

            $now = Carbon::now();
            $locked->forceFill([
                'reviewer_id' => $reviewer->id,
                'assigned_at' => $locked->assigned_at ?? $now,
                'started_at' => $locked->started_at ?? $now,
            ])->save();
            Partner::query()->withoutGlobalScopes()->whereKey($locked->partner_id)
                ->where('status', PartnerStatus::Submitted)
                ->update(['status' => PartnerStatus::InReview->value, 'updated_at' => $now]);

            $this->audit->by($reviewer)->record(PartnersAuditAction::REVIEW_STARTED, $locked, meta: [
                'review' => $locked->ulid,
                'user' => $reviewer->ulid,
            ]);
            $review?->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
