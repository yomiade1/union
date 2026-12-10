<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist\Handlers;

use Modules\Partners\Actions\SetRequirementStatus;
use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Panels\Partner\Pages\Team;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Scopes\PartnerScope;

/**
 * The "Invite your staff" task (S5.08, PARTNERS §8): done on the Team page.
 * Passed while the partner has more than one active person; else back to do.
 * Optional on the Standard set, so it never blocks. Kept in step by
 * AddPartnerUser and RemovePartnerUser; a waived task is left alone.
 */
final class TeamTask implements TaskHandler
{
    public function url(Partner $partner, ResolvedRequirement $requirement): string
    {
        return Team::getUrl(panel: 'partner', tenant: $partner);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void
    {
        if ($row->status === RequirementStatus::Waived) {
            return;
        }
        $status = self::meets($partner) ? RequirementStatus::Passed : RequirementStatus::Missing;
        if ($row->status !== $status) {
            app(SetRequirementStatus::class)->handle($row, $status);
        }
    }

    /**
     * Refreshes every applying team task of the partner.
     */
    public function refreshPartner(Partner $partner): void
    {
        $keys = array_map(fn (ResolvedRequirement $r): string => $r->key, array_filter(
            app(RequirementResolver::class)->for($partner), fn (ResolvedRequirement $r): bool => $r->type === RequirementType::Team,
        ));
        if ($keys === []) {
            return;
        }
        PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->where('applies', true)->whereIn('requirement_key', $keys)->get()
            ->each(fn (PartnerRequirement $row) => $this->refresh($partner, $row));
    }

    /**
     * Whether someone besides the first person is active on the team.
     */
    public static function meets(Partner $partner): bool
    {
        return PartnerUser::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->where('status', PartnerUserStatus::Active->value)->count() > 1;
    }
}
