<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\ReviewItemResult;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Reviews\ReviewAccess;

/**
 * A reviewer answers one checklist item of an open round (S5.04, ADR-046):
 * pass, fail (with a note of 5–500 characters) or no answer. Writes
 * checklist.{key} with the reviewer's ulid and the time. On an unassigned round
 * the reviewer takes it; the first answer sets started_at and moves the
 * partner to in_review. Not audited per answer: the decision audits counts.
 */
final readonly class AnswerReviewItem
{
    public const int NOTE_MIN = 5;

    public const int NOTE_MAX = 500;

    public function __construct(private ConnectionInterface $db) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $reviewer, PartnerReview $review, string $key, ?ReviewItemResult $result, ?string $note): void
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);
        if ($result === ReviewItemResult::Fail && ($note === null || mb_strlen($note) < self::NOTE_MIN)) {
            throw ValidationException::withMessages(['note' => __('partners.admin.review.errors.note', ['min' => self::NOTE_MIN, 'max' => self::NOTE_MAX])]);
        }
        if ($note !== null && mb_strlen($note) > self::NOTE_MAX) {
            throw ValidationException::withMessages(['note' => __('partners.admin.review.errors.note', ['min' => self::NOTE_MIN, 'max' => self::NOTE_MAX])]);
        }

        $this->db->transaction(function () use ($reviewer, $review, $key, $result, $note): void {
            $locked = PartnerReview::query()->withoutGlobalScopes()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            if (! ReviewAccess::mayWork($reviewer, $locked)) {
                throw new AuthorizationException(__('partners.admin.review.not_yours'));
            }
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['review' => __('partners.admin.reviews.errors.closed')]);
            }
            $checklist = $locked->checklist;
            if (! array_key_exists($key, $checklist)) {
                throw ValidationException::withMessages(['key' => __('partners.admin.review.errors.unknown_item')]);
            }

            $now = Carbon::now();
            $checklist[$key] = ['result' => $result?->value, 'note' => $note, 'by' => $reviewer->ulid, 'at' => $now->toIso8601String()];
            $locked->forceFill([
                'checklist' => $checklist,
                'reviewer_id' => $locked->reviewer_id ?? $reviewer->id,
                'assigned_at' => $locked->assigned_at ?? $now,
                'started_at' => $locked->started_at ?? $now,
            ])->save();
            Partner::query()->withoutGlobalScopes()->whereKey($locked->partner_id)->where('status', PartnerStatus::Submitted)
                ->update(['status' => PartnerStatus::InReview->value, 'updated_at' => $now]);

            $review->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
