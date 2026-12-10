<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Checklist\ChecklistTask;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Events\PartnerSubmitted;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\ReviewRequest;
use Modules\Partners\Notifications\ApplicationSubmitted;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\WorkingDays;

/**
 * "Send for review" (S4.10, PARTNERS §5 Stage 2): someone holding
 * partners.business.manage at the partner sends it once every needed task is
 * done and the partner is editable; after changes were asked for, only once
 * every change request is resolved (S5.06). Status submitted, review due in
 * partners.review_sla_days working days (17:00 Lagos). After the commit the
 * contact email gets ApplicationSubmitted and PartnerSubmitted is dispatched.
 */
final readonly class SubmitPartnerForReview
{
    public const string PERMISSION = 'partners.business.manage';

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, Partner $partner): void
    {
        if (! PartnerAccess::allows($actor, self::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $days = self::slaDays();
        $this->db->transaction(function () use ($actor, $partner, $days): void {
            $locked = Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isEditable()) {
                throw ValidationException::withMessages(['checklist' => __('partners.review.not_editable')]);
            }
            if ($locked->status === PartnerStatus::ChangesRequested && ReviewRequest::openFor($locked)->exists()) {
                throw ValidationException::withMessages(['checklist' => __('partners.review.requests_open')]);
            }
            $left = Checklist::for($locked)->blockingLeft();
            if ($left !== []) {
                throw ValidationException::withMessages(['checklist' => trans_choice('partners.review.blocking', count($left), [
                    'count' => count($left),
                    'tasks' => implode(', ', array_map(fn (ChecklistTask $task): string => $task->label, $left)),
                ])]);
            }

            $now = Carbon::now();
            $old = $locked->status;
            $locked->forceFill([
                'status' => PartnerStatus::Submitted,
                'submitted_at' => $now,
                'review_due_at' => WorkingDays::add($now, $days)->setTimezone((string) config('app.timezone')),
            ])->save();
            $partner->setRawAttributes($locked->getAttributes(), true);

            $this->audit->by($actor)->record(PartnersAuditAction::PARTNER_SUBMITTED, $locked, before: [
                'status' => $old->value,
            ], after: [
                'status' => PartnerStatus::Submitted->value,
            ], meta: [
                'partner' => $locked->ulid,
            ]);
        });

        Notification::route('mail', $partner->contact_email)
            ->notify(new ApplicationSubmitted($partner->trading_name, $days));
        PartnerSubmitted::dispatch($partner->id);
    }

    public static function slaDays(): int
    {
        $days = setting('partners.review_sla_days');

        return is_int($days) ? $days : 2;
    }
}
