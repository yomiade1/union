<?php

declare(strict_types=1);

namespace Modules\Partners\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Modules\Partners\Actions\OpenReviewRound;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Events\PartnerSubmitted;
use Modules\Partners\Models\Partner;
use Modules\Partners\Reviews\ReviewAssigner;

/**
 * A partner sent itself for review (S5.01): open its review round and, unless
 * partners.review.assignment is manual, give it to the next reviewer (S5.03). Skips a
 * partner that is gone or no longer submitted by the time the job runs.
 */
final class OpenReviewOnSubmit implements ShouldQueue, ShouldQueueAfterCommit
{
    public string $queue = 'default';

    public function __construct(
        private readonly OpenReviewRound $open,
        private readonly ReviewAssigner $assigner,
    ) {}

    public function handle(PartnerSubmitted $event): void
    {
        $partner = Partner::query()->withoutGlobalScopes()->find($event->partnerId);
        if ($partner === null || $partner->status !== PartnerStatus::Submitted) {
            return;
        }

        $review = $this->open->handle($partner);
        if ($review->reviewer_id === null && setting('partners.review.assignment') !== 'manual') {
            $this->assigner->assign($review);
        }
    }
}
