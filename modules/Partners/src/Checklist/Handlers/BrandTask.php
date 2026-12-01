<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist\Handlers;

use Modules\Partners\Actions\SetRequirementStatus;
use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Resources\BrandResource;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Scopes\PartnerScope;

/**
 * The "Logo and description" task (S4.18, DESIGN §3): done on the primary
 * brand's edit page. Passed when the primary brand has an English description
 * of at least DESCRIPTION_MIN characters and, when the requirement's
 * rules.needs_logo is set, a logo; else back to do. Kept in step by SaveBrand,
 * UploadBrandLogo and MakePrimaryBrand while the partner is editable or live
 * (PARTNERS §11); a waived task is left alone.
 */
final class BrandTask implements TaskHandler
{
    /** English characters the primary brand's description needs for the task to pass. */
    public const int DESCRIPTION_MIN = 20;

    public function url(Partner $partner, ResolvedRequirement $requirement): string
    {
        $primary = PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->where('is_primary', true)->first();

        return $primary === null
            ? BrandResource::getUrl('index', panel: 'partner', tenant: $partner)
            : BrandResource::getUrl('edit', ['record' => $primary], panel: 'partner', tenant: $partner);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void
    {
        foreach (app(RequirementResolver::class)->for($partner) as $requirement) {
            if ($requirement->key === $row->requirement_key && $requirement->type === RequirementType::Brand) {
                $this->apply($partner, $row, $requirement);
            }
        }
    }

    /**
     * Refreshes every applying brand task of the partner.
     */
    public function refreshPartner(Partner $partner): void
    {
        if (! $partner->isEditable() && ! $partner->isLive()) {
            return;
        }

        $requirements = array_filter(app(RequirementResolver::class)->for($partner), fn (ResolvedRequirement $r): bool => $r->type === RequirementType::Brand);
        if ($requirements === []) {
            return;
        }
        $rows = PartnerRequirement::query()->where('partner_id', $partner->id)->where('applies', true)
            ->whereIn('requirement_key', array_map(fn (ResolvedRequirement $r): string => $r->key, $requirements))
            ->get()->keyBy('requirement_key');

        foreach ($requirements as $requirement) {
            $row = $rows->get($requirement->key);
            if ($row instanceof PartnerRequirement) {
                $this->apply($partner, $row, $requirement);
            }
        }
    }

    /**
     * Whether the partner's primary brand meets the task (an English description long enough, and a logo when asked).
     */
    public static function meets(Partner $partner, bool $needsLogo): bool
    {
        $primary = PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->where('is_primary', true)->first();
        if ($primary === null) {
            return false;
        }
        $english = trim((string) ($primary->description['en'] ?? ''));

        return mb_strlen($english) >= self::DESCRIPTION_MIN && (! $needsLogo || $primary->logo_media_id !== null);
    }

    private function apply(Partner $partner, PartnerRequirement $row, ResolvedRequirement $requirement): void
    {
        if ($row->status === RequirementStatus::Waived) {
            return;
        }

        $status = self::meets($partner, (bool) ($requirement->rules['needs_logo'] ?? false)) ? RequirementStatus::Passed : RequirementStatus::Missing;
        if ($row->status !== $status) {
            app(SetRequirementStatus::class)->handle($row, $status);
        }
    }
}
