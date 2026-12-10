<?php

declare(strict_types=1);

namespace Modules\Partners\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Validation\ValidationException;
use Modules\Partners\Actions\AssignReview;
use Modules\Partners\Actions\OpenReviewRound;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Events\PartnerSubmitted;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Reviews\ReviewAssigner;

/**
 * A partner sent itself for review (S5.01): open its review round and, unless
 * partners.review.assignment is manual, give it to the next reviewer (S5.03). Skips a
 * partner that is gone or no longer submitted by the time the job runs. A round
 * sent again after changes keeps its reviewer when they can still review (S5.06).
 */
final class OpenReviewOnSubmit implements ShouldQueue, ShouldQueueAfterCommit
{
    public string $queue = 'default';

    public function __construct(
        private readonly OpenReviewRound $open,
        private readonly ReviewAssigner $assigner,
        private readonly AssignReview $assign,
    ) {}

    public function handle(PartnerSubmitted $event): void
    {
        $partner = Partner::query()->withoutGlobalScopes()->find($event->partnerId);
        if ($partner === null || $partner->status !== PartnerStatus::Submitted) {
            return;
        }

        $review = $this->open->handle($partner);
        if ($review->reviewer_id === null) {
            $this->keepReviewer($review);
        }
        if ($review->reviewer_id === null && setting('partners.review.assignment') !== 'manual') {
            $this->assigner->assign($review);
        }
    }

    /**
     * A round sent again after changes goes back to the reviewer of the round that asked for them, while they can
     * still review (S5.06).
     */
    private function keepReviewer(PartnerReview $review): void
    {
        $previous = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $review->partner_id)
            ->where('round', $review->round - 1)->where('decision', ReviewDecision::ChangesRequested)->first();
        $reviewer = $previous?->reviewer;
        if ($reviewer === null) {
            return;
        }
        try {
            $this->assign->assign($review, $reviewer, 'system');
        } catch (ValidationException) {
            // No longer an active reviewer: the round robin or a person picks one.
        }
    }
}
