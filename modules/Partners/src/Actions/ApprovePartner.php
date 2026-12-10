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
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Agreements\Agreements;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Checklist\ChecklistTask;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Enums\ReviewItemResult;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Events\PartnerWentLive;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Notifications\PartnerLive;
use Modules\Partners\Notifications\SecondApprovalNeeded;
use Modules\Partners\Reviews\TwoPersonRule;
use Modules\Partners\Support\PartnerOwners;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Approves a partner (S5.05, ADR-046, PTR-07): partners.reviews.decide, round
 * open, every checklist item passed, every needed task passed or waived, the
 * partner agreement in force signed. When TwoPersonRule applies the first
 * approval is recorded and waits for a different person. The final approval
 * decides the round, sets the partner live (went_live_at kept if set), audits
 * partners.review.approved and, after commit, fires PartnerWentLive and tells
 * the contact email and owners (PartnerLive).
 */
final readonly class ApprovePartner
{
    public const string PERMISSION = 'partners.reviews.decide';

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private Agreements $agreements,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $reviewer, PartnerReview $review): PartnerReview
    {
        if (! PlatformPermission::check($reviewer, self::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $outcome = $this->db->transaction(function () use ($reviewer, $review): array {
            $locked = PartnerReview::query()->withoutGlobalScopes()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            $partner = Partner::query()->withoutGlobalScopes()->whereKey($locked->partner_id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['review' => __('partners.admin.reviews.errors.closed')]);
            }
            $this->refuseUnlessReady($locked, $partner);

            $now = Carbon::now();
            $twoPerson = TwoPersonRule::needed($partner);
            if ($twoPerson && $locked->first_approved_by === null) {
                $locked->forceFill(['first_approved_by' => $reviewer->id, 'first_approved_at' => $now])->save();
                $this->audit->by($reviewer)->record(PartnersAuditAction::REVIEW_FIRST_APPROVED, $locked, meta: [
                    'partner' => $partner->ulid,
                    'round' => $locked->round,
                ]);
                $review->setRawAttributes($locked->getAttributes(), true);

                return ['live' => false, 'partner' => $partner, 'review' => $locked];
            }
            if ($twoPerson && $locked->first_approved_by === $reviewer->id) {
                throw ValidationException::withMessages(['review' => __('partners.admin.review.errors.same_person')]);
            }

            $locked->forceFill([
                'status' => ReviewStatus::Decided,
                'decision' => ReviewDecision::Approved,
                'decided_by' => $reviewer->id,
                'decided_at' => $now,
            ])->save();
            $old = $partner->status;
            $partner->forceFill([
                'status' => PartnerStatus::Live,
                'went_live_at' => $partner->went_live_at ?? $now,
                'review_due_at' => null,
            ])->save();

            $this->audit->by($reviewer)->record(PartnersAuditAction::REVIEW_APPROVED, $locked, before: [
                'status' => $old->value,
            ], after: [
                'status' => PartnerStatus::Live->value,
            ], meta: [
                'partner' => $partner->ulid,
                'round' => $locked->round,
                'items_ok' => count($locked->checklist),
                'two_person' => $twoPerson,
            ]);
            $review->setRawAttributes($locked->getAttributes(), true);

            return ['live' => true, 'partner' => $partner, 'review' => $locked];
        });

        /** @var Partner $partner */
        $partner = $outcome['partner'];
        /** @var PartnerReview $decided */
        $decided = $outcome['review'];
        if ($outcome['live'] === true) {
            PartnerWentLive::dispatch($partner->id);
            $notice = new PartnerLive($partner->ulid, $partner->trading_name);
            Notification::route('mail', $partner->contact_email)->notify($notice);
            Notification::send(PartnerOwners::of($partner), $notice);
        } else {
            $partner->loadMissing('type');
            Notification::send($this->otherDeciders($reviewer), new SecondApprovalNeeded($decided->ulid, $partner->trading_name,
                $partner->type?->label() ?? '', $decided->sla_due_at->toIso8601String()));
        }

        return $decided;
    }

    /**
     * @throws ValidationException
     */
    private function refuseUnlessReady(PartnerReview $review, Partner $partner): void
    {
        foreach ($review->items() as $row) {
            if ($row['result'] !== ReviewItemResult::Pass) {
                throw ValidationException::withMessages(['review' => __('partners.admin.review.errors.checklist')]);
            }
        }

        $open = array_values(array_filter(
            Checklist::for($partner)->tasks(),
            fn (ChecklistTask $task): bool => $task->blocking && ! in_array($task->status, [RequirementStatus::Passed, RequirementStatus::Waived], true),
        ));
        if ($open !== []) {
            throw ValidationException::withMessages(['review' => __('partners.admin.review.errors.tasks', [
                'tasks' => implode(', ', array_map(fn (ChecklistTask $task): string => $task->label, $open)),
            ])]);
        }

        $agreement = $this->agreements->current(AgreementType::Partner);
        if ($agreement === null || $this->agreements->signedBy($partner, $agreement) === null) {
            throw ValidationException::withMessages(['review' => __('partners.admin.review.errors.agreement')]);
        }
    }

    /**
     * @return list<User>
     */
    private function otherDeciders(User $first): array
    {
        try {
            return array_values(User::permission(self::PERMISSION)->where('type', UserType::Staff)
                ->where('status', UserStatus::Active)->whereKeyNot($first->id)->get()->all());
        } catch (PermissionDoesNotExist) {
            return [];
        }
    }
}
