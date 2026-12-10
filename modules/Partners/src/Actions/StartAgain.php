<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerAccess;

/**
 * "Start again" after a rejection (S5.05, ADR-046): partners.business.manage
 * at the partner, status rejected and today (Lagos) on or after
 * reapply_after. The same record goes back to draft; tasks stay as they are.
 * Audited partners.partner.started_again.
 */
final readonly class StartAgain
{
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
        if (! PartnerAccess::allows($actor, SubmitPartnerForReview::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->db->transaction(function () use ($actor, $partner): void {
            $locked = Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PartnerStatus::Rejected) {
                throw ValidationException::withMessages(['partner' => __('partners.review.start_again_not_rejected')]);
            }
            if (! self::open($locked)) {
                throw ValidationException::withMessages(['partner' => __('partners.review.start_again_on', [
                    'date' => $locked->reapply_after?->translatedFormat('j F Y') ?? '',
                ])]);
            }

            $locked->forceFill(['status' => PartnerStatus::Draft])->save();
            $partner->setRawAttributes($locked->getAttributes(), true);
            $this->audit->by($actor)->record(PartnersAuditAction::PARTNER_STARTED_AGAIN, $locked, before: [
                'status' => PartnerStatus::Rejected->value,
            ], after: [
                'status' => PartnerStatus::Draft->value,
            ], meta: [
                'partner' => $locked->ulid,
            ]);
        });
    }

    /**
     * A rejected partner may start again from its reapply_after date (Lagos).
     */
    public static function open(Partner $partner): bool
    {
        $today = CarbonImmutable::now(PublishAgreement::TIMEZONE)->toDateString();

        return $partner->reapply_after === null || $partner->reapply_after->toDateString() <= $today;
    }
}
