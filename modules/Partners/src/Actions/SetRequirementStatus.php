<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Support\Carbon;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Scopes\PartnerScope;

/**
 * The one writer of partner_requirements.status (S4.10, ADR-039). Sets
 * submitted_at when a task is sent, decided_at for a decision (passed,
 * failed, waived, expired), completed_by_user_id for whoever did it, and the
 * note shown to the partner when given. Audits only changes by staff or by
 * the system (checks, expiry): the action that saved a partner's own value
 * audits that. A task done again closes the change requests it answers (S5.06).
 */
final readonly class SetRequirementStatus
{
    public function __construct(
        private Audit $audit,
        private ResolveReviewRequests $resolve,
    ) {}

    public function handle(PartnerRequirement $row, RequirementStatus $status, ?User $by = null, ?string $note = null): void
    {
        $old = $row->status;
        $now = Carbon::now();

        $row->forceFill(['status' => $status]);
        if ($status === RequirementStatus::Submitted) {
            $row->forceFill(['submitted_at' => $now, 'decided_at' => null]);
        } elseif ($status->isDecision()) {
            $row->forceFill(['decided_at' => $now]);
        } else {
            $row->forceFill(['submitted_at' => null, 'decided_at' => null]);
        }
        if ($status->isDone() && $by !== null) {
            $row->forceFill(['completed_by_user_id' => $by->id]);
        }
        if ($note !== null) {
            $row->forceFill(['note' => trim($note) === '' ? null : mb_substr(trim($note), 0, 500)]);
        }
        $row->save();

        $partner = null;
        if ($status->isDone() && ! $old->isDone()) {
            $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->find($row->partner_id);
            if ($partner !== null) {
                $this->resolve->handle($partner);
            }
        }

        if ($old !== $status && ($by === null || $by->type === UserType::Staff)) {
            $partner ??= Partner::query()->withoutGlobalScope(PartnerScope::class)->find($row->partner_id);
            $this->audit->by($by ?? 'system')->record(PartnersAuditAction::REQUIREMENT_STATUS_CHANGED, $partner, meta: [
                'partner' => $partner?->ulid,
                'requirement' => $row->requirement_key,
                'old' => $old->value,
                'new' => $status->value,
            ]);
        }
    }
}
