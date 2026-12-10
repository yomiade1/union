<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Enums\ReviewItemResult;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Reviews\ReviewChecklist;

/**
 * Opens the review round for a partner that was sent for review (S5.01,
 * ADR-046). Only a submitted partner; a second call returns the open round.
 * Round = last + 1, due at the partner's review_due_at, checklist keys from
 * ReviewChecklist with no answers, except the passes (and notes) of the last
 * decided round that asked for changes, which carry forward (PTR-07).
 * Audited partners.review.opened (partner, round) by the system.
 */
final readonly class OpenReviewRound
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
    ) {}

    public function handle(Partner $partner): PartnerReview
    {
        return $this->db->transaction(function () use ($partner): PartnerReview {
            $locked = Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PartnerStatus::Submitted) {
                throw new LogicException('Only a submitted partner can have a review round opened.');
            }

            $rounds = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $locked->id);
            $open = (clone $rounds)->where('status', ReviewStatus::Open)->first();
            if ($open !== null) {
                return $open;
            }

            $last = (clone $rounds)->orderByDesc('round')->first();
            $carried = [];
            $previous = (clone $rounds)->where('status', ReviewStatus::Decided)->orderByDesc('round')->first();
            if ($previous !== null && $previous->decision === ReviewDecision::ChangesRequested) {
                foreach ($previous->checklist as $key => $answer) {
                    if (($answer['result'] ?? null) === ReviewItemResult::Pass->value) {
                        $carried[$key] = $answer;
                    }
                }
            }

            $checklist = [];
            foreach (ReviewChecklist::for($locked) as $item) {
                $checklist[$item->key] = $carried[$item->key] ?? ['result' => null, 'note' => null, 'by' => null, 'at' => null];
            }

            $review = new PartnerReview;
            $review->forceFill([
                'partner_id' => $locked->id,
                'round' => ($last->round ?? 0) + 1,
                'status' => ReviewStatus::Open,
                'sla_due_at' => $locked->review_due_at ?? Carbon::now(),
                'checklist' => $checklist,
            ])->save();

            $this->audit->by('system')->record(PartnersAuditAction::REVIEW_OPENED, $review, meta: [
                'partner' => $locked->ulid,
                'round' => $review->round,
            ]);

            return $review;
        });
    }
}
