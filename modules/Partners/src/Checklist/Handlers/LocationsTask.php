<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist\Handlers;

use Modules\Identity\Models\User;
use Modules\Partners\Actions\SetRequirementStatus;
use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Locations\InvalidHours;
use Modules\Partners\Locations\OpeningHours;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Resources\LocationResource;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Scopes\PartnerScope;

/**
 * The "Locations and opening hours" task (S4.19, PTR-04): done on the
 * Locations pages. Passed when the partner has at least rules.min open
 * locations and every one of them opens on at least one day; else back to do.
 * Kept in step by SaveLocation and CloseLocation while the partner is
 * editable or live; a waived task is left alone.
 */
final class LocationsTask implements TaskHandler
{
    public function url(Partner $partner, ResolvedRequirement $requirement): string
    {
        return LocationResource::getUrl('index', panel: 'partner', tenant: $partner);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void
    {
        foreach (app(RequirementResolver::class)->for($partner) as $requirement) {
            if ($requirement->key === $row->requirement_key && $requirement->type === RequirementType::Locations) {
                $this->apply($partner, $row, $requirement);
            }
        }
    }

    /**
     * Refreshes every applying locations task of the partner. $by is the staff member who saved a location for a
     * partner our team set up (S4.24), so a task it completes shows "Our team filled this in".
     */
    public function refreshPartner(Partner $partner, ?User $by = null): void
    {
        if (! $partner->isEditable() && ! $partner->isLive()) {
            return;
        }

        $requirements = array_filter(app(RequirementResolver::class)->for($partner), fn (ResolvedRequirement $r): bool => $r->type === RequirementType::Locations);
        if ($requirements === []) {
            return;
        }
        $rows = PartnerRequirement::query()->where('partner_id', $partner->id)->where('applies', true)
            ->whereIn('requirement_key', array_map(fn (ResolvedRequirement $r): string => $r->key, $requirements))
            ->get()->keyBy('requirement_key');

        foreach ($requirements as $requirement) {
            $row = $rows->get($requirement->key);
            if ($row instanceof PartnerRequirement) {
                $this->apply($partner, $row, $requirement, $by);
            }
        }
    }

    /**
     * Whether the partner has at least $min open locations, each open on some day.
     */
    public static function meets(Partner $partner, int $min): bool
    {
        $locations = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->where('status', LocationStatus::Active->value)
            ->get(['id', 'hours']);
        if ($locations->count() < max(1, $min)) {
            return false;
        }

        foreach ($locations as $location) {
            try {
                if (! OpeningHours::fromArray($location->hours)->hasOpenDay()) {
                    return false;
                }
            } catch (InvalidHours) {
                return false;
            }
        }

        return true;
    }

    private function apply(Partner $partner, PartnerRequirement $row, ResolvedRequirement $requirement, ?User $by = null): void
    {
        if ($row->status === RequirementStatus::Waived) {
            return;
        }

        $min = is_numeric($requirement->rules['min'] ?? null) ? (int) $requirement->rules['min'] : 1;
        $status = self::meets($partner, $min) ? RequirementStatus::Passed : RequirementStatus::Missing;
        if ($row->status !== $status) {
            app(SetRequirementStatus::class)->handle($row, $status, $by);
        }
    }
}
