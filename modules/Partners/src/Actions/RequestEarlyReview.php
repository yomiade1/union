<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;

/**
 * Asks for one task to be reviewed before the rest (S4.10, PARTNERS §5 Stage
 * 2), such as a licence that takes time. The task must have been sent and not
 * yet decided. The review queue reads early_review_at in M5.
 */
final readonly class RequestEarlyReview
{
    public function __construct(private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, PartnerRequirement $row): void
    {
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($row->partner_id);
        if (! PartnerAccess::allows($actor, SubmitPartnerForReview::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if ($row->status !== RequirementStatus::Submitted || $row->decided_at !== null || ! $row->applies) {
            throw ValidationException::withMessages(['requirement' => __('partners.review.early_not_sent')]);
        }

        $row->forceFill(['early_review_at' => Carbon::now()])->save();
        $this->audit->by($actor)->record(PartnersAuditAction::REQUIREMENT_EARLY_REVIEW, $partner, meta: [
            'partner' => $partner->ulid,
            'requirement' => $row->requirement_key,
        ]);
    }
}
