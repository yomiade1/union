<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\RejectReason;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Notifications\PartnerRejected;
use Modules\Partners\Support\PartnerOwners;

/**
 * Rejects a partner (S5.05, ADR-046): partners.reviews.decide, round open, a
 * reason and a message of 20–2000 characters (never a silent rejection). The
 * round is decided `rejected`; the partner is `rejected` and may start again
 * from Lagos today + partners.review.reapply_days. Audited
 * partners.review.rejected (partner, round, reason, note_set); the contact
 * email and owners get PartnerRejected.
 */
final readonly class RejectPartner
{
    public const int MESSAGE_MIN = 20;

    public const int MESSAGE_MAX = 2000;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $reviewer, PartnerReview $review, RejectReason $reason, string $message): void
    {
        if (! PlatformPermission::check($reviewer, ApprovePartner::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        $message = trim($message);
        if (mb_strlen($message) < self::MESSAGE_MIN || mb_strlen($message) > self::MESSAGE_MAX) {
            throw ValidationException::withMessages(['message' => __('partners.admin.review.errors.message', ['min' => self::MESSAGE_MIN, 'max' => self::MESSAGE_MAX])]);
        }

        $partner = $this->db->transaction(function () use ($reviewer, $review, $reason, $message): Partner {
            $locked = PartnerReview::query()->withoutGlobalScopes()->whereKey($review->id)->lockForUpdate()->firstOrFail();
            $partner = Partner::query()->withoutGlobalScopes()->whereKey($locked->partner_id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['review' => __('partners.admin.reviews.errors.closed')]);
            }

            $now = Carbon::now();
            $days = setting('partners.review.reapply_days');
            $locked->forceFill([
                'status' => ReviewStatus::Decided,
                'decision' => ReviewDecision::Rejected,
                'reason' => $reason,
                'message' => $message,
                'decided_by' => $reviewer->id,
                'decided_at' => $now,
            ])->save();
            $old = $partner->status;
            $partner->forceFill([
                'status' => PartnerStatus::Rejected,
                'reapply_after' => CarbonImmutable::now(PublishAgreement::TIMEZONE)->startOfDay()->addDays(is_int($days) ? $days : 30)->toDateString(),
                'review_due_at' => null,
            ])->save();

            $this->audit->by($reviewer)->record(PartnersAuditAction::REVIEW_REJECTED, $locked, before: [
                'status' => $old->value,
            ], after: [
                'status' => PartnerStatus::Rejected->value,
            ], meta: [
                'partner' => $partner->ulid,
                'round' => $locked->round,
                'reason' => $reason->value,
                'note_set' => true,
            ]);
            $review->setRawAttributes($locked->getAttributes(), true);

            return $partner;
        });

        $notice = new PartnerRejected($partner->ulid, $partner->trading_name, $reason->value, $message, (string) $partner->reapply_after?->toDateString());
        Notification::route('mail', $partner->contact_email)->notify($notice);
        Notification::send(PartnerOwners::of($partner), $notice);
    }
}
