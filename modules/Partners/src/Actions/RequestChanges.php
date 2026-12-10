<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Data\ChangeItem;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Models\ReviewRequest;
use Modules\Partners\Notifications\ChangesRequested;
use Modules\Partners\Reviews\FieldOwners;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerOwners;

/**
 * "Request changes" (S5.06, PTR-07, ADR-046): partners.reviews.decide, round
 * open, 1–30 items, each a task of the partner or a business field held by one
 * of its tasks, with a note of 5–500 characters. The round is decided
 * `changes_requested`; the partner is `changes_requested`; each named task (and
 * the task holding each named field) goes to failed with the notes; every
 * other task is left as it is. One review_requests row per item. Audited
 * partners.review.changes_requested (partner, round, tasks, fields, note_set),
 * never the notes. People who manage the business get ChangesRequested.
 */
final readonly class RequestChanges
{
    public const int ITEMS_MAX = 30;

    public const int NOTE_MIN = 5;

    public const int NOTE_MAX = 500;

    public const int MESSAGE_MAX = 2000;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private SetRequirementStatus $status,
    ) {}

    /**
     * @param  list<ChangeItem>  $items
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $reviewer, PartnerReview $review, array $items, ?string $message = null): void
    {
        if (! PlatformPermission::check($reviewer, ApprovePartner::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        $items = $this->clean($items);
        $message = $message === null || trim($message) === '' ? null : trim($message);
        if ($message !== null && mb_strlen($message) > self::MESSAGE_MAX) {
            throw ValidationException::withMessages(['message' => __('partners.admin.review.errors.message', ['min' => 1, 'max' => self::MESSAGE_MAX])]);
        }

        [$partner, $labels] = $this->db->transaction(function () use ($reviewer, $review, $items, $message): array {
            $locked = PartnerReview::query()->withoutGlobalScopes()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            $partner = Partner::query()->withoutGlobalScopes()->whereKey($locked->partner_id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['review' => __('partners.admin.reviews.errors.closed')]);
            }

            $rows = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
                ->where('partner_id', $partner->id)->where('applies', true)->get()->keyBy('requirement_key');

            /** @var array<string, list<string>> $notes task key => notes */
            $notes = [];
            $tasks = [];
            $fields = [];
            foreach ($items as $item) {
                if ($item->target === ChangeItem::TASK) {
                    if (! $rows->has($item->key)) {
                        throw ValidationException::withMessages(['items' => __('partners.admin.review.request_errors.unknown')]);
                    }
                    $notes[$item->key][] = $item->note;
                    $tasks[] = $item->key;

                    continue;
                }
                $field = PartnerField::tryFrom($item->key);
                $owner = $field === null ? null : FieldOwners::of($partner, $field);
                if ($owner === null || ! $rows->has($owner)) {
                    throw ValidationException::withMessages(['items' => __('partners.admin.review.request_errors.unknown')]);
                }
                $notes[$owner][] = $item->note;
                $fields[] = $item->key;
            }

            // Every named task fails first, so no request is resolved by another task's change in this call.
            foreach ($notes as $key => $lines) {
                $row = $rows->get($key);
                if ($row instanceof PartnerRequirement) {
                    $this->status->handle($row, RequirementStatus::Failed, $reviewer, implode(' · ', $lines));
                }
            }

            $now = Carbon::now();
            foreach ($items as $item) {
                (new ReviewRequest)->forceFill([
                    'partner_review_id' => $locked->id,
                    'partner_id' => $partner->id,
                    'target' => $item->target,
                    'key' => $item->key,
                    'note' => $item->note,
                ])->save();
            }

            $locked->forceFill([
                'status' => ReviewStatus::Decided,
                'decision' => ReviewDecision::ChangesRequested,
                'message' => $message,
                'decided_by' => $reviewer->id,
                'decided_at' => $now,
            ])->save();
            $old = $partner->status;
            $partner->forceFill([
                'status' => PartnerStatus::ChangesRequested,
                'review_due_at' => null,
            ])->save();

            $this->audit->by($reviewer)->record(PartnersAuditAction::REVIEW_CHANGES_REQUESTED, $locked, before: [
                'status' => $old->value,
            ], after: [
                'status' => PartnerStatus::ChangesRequested->value,
            ], meta: [
                'partner' => $partner->ulid,
                'round' => $locked->round,
                'tasks' => $tasks,
                'fields' => $fields,
                'note_set' => true,
            ]);
            $review->setRawAttributes($locked->getAttributes(), true);

            return [$partner, self::labels($partner, $items)];
        });

        $notice = new ChangesRequested($partner->ulid, $partner->trading_name, $labels);
        $people = PartnerOwners::withPermission($partner, SubmitPartnerForReview::PERMISSION);
        $emails = array_map(fn (User $user): string => mb_strtolower((string) $user->email), $people);
        if (! in_array(mb_strtolower($partner->contact_email), $emails, true)) {
            Notification::route('mail', $partner->contact_email)->notify($notice);
        }
        Notification::send($people, $notice);
    }

    /**
     * What the partner sees for each item: the task's label or the field's name.
     *
     * @param  list<ChangeItem>  $items
     * @return list<string>
     */
    public static function labels(Partner $partner, array $items): array
    {
        $checklist = Checklist::for($partner);

        return array_map(fn (ChangeItem $item): string => $item->target === ChangeItem::TASK
            ? ($checklist->find($item->key)->label ?? $item->key)
            : (string) __('partners.task.fields.'.$item->key), $items);
    }

    /**
     * Trims the notes, drops repeated items and checks the count, targets and note lengths.
     *
     * @param  list<ChangeItem>  $items
     * @return list<ChangeItem>
     *
     * @throws ValidationException
     */
    private function clean(array $items): array
    {
        $kept = [];
        foreach ($items as $item) {
            if (! in_array($item->target, [ChangeItem::TASK, ChangeItem::FIELD], true)) {
                throw ValidationException::withMessages(['items' => __('partners.admin.review.request_errors.unknown')]);
            }
            $note = trim($item->note);
            if (mb_strlen($note) < self::NOTE_MIN || mb_strlen($note) > self::NOTE_MAX) {
                throw ValidationException::withMessages(['items' => __('partners.admin.review.errors.note', ['min' => self::NOTE_MIN, 'max' => self::NOTE_MAX])]);
            }
            $kept[$item->target.':'.$item->key] ??= new ChangeItem($item->target, $item->key, $note);
        }
        if ($kept === [] || count($kept) > self::ITEMS_MAX) {
            throw ValidationException::withMessages(['items' => __('partners.admin.review.request_errors.count', ['max' => self::ITEMS_MAX])]);
        }

        return array_values($kept);
    }
}
