<?php

declare(strict_types=1);

namespace Modules\Offers\Checklist;

use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Offers\Panels\Partner\Resources\OfferResource;
use Modules\Partners\Actions\SetRequirementStatus;
use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Scopes\PartnerScope;

/**
 * The "Your first deal" task (S5.12, PARTNERS §5 Stage 3), registered by
 * Offers for requirement type `offer`: done in the builder (the newest draft,
 * else the deals list). Passed when at least rules.min of the partner's deals
 * are in review (sent, or held with the application), scheduled or live; else
 * back to do. A waived task is left alone.
 */
final class OfferTask implements TaskHandler
{
    /** Statuses that count as a deal sent. */
    public const array SENT = [OfferStatus::InReview, OfferStatus::Scheduled, OfferStatus::Live];

    public function url(Partner $partner, ResolvedRequirement $requirement): string
    {
        $draft = Offer::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->whereIn('status', [OfferStatus::Draft->value, OfferStatus::ChangesRequested->value])->latest('id')->first();

        return $draft === null
            ? OfferResource::getUrl('index', panel: 'partner', tenant: $partner)
            : OfferResource::getUrl('build', ['record' => $draft], panel: 'partner', tenant: $partner);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void
    {
        foreach (app(RequirementResolver::class)->for($partner) as $requirement) {
            if ($requirement->key === $row->requirement_key && $requirement->type === RequirementType::Offer) {
                $this->apply($partner, $row, $requirement);
            }
        }
    }

    /**
     * Refreshes every applying deal task of the partner.
     */
    public function refreshPartner(Partner $partner): void
    {
        $requirements = array_filter(app(RequirementResolver::class)->for($partner), fn (ResolvedRequirement $r): bool => $r->type === RequirementType::Offer);
        if ($requirements === []) {
            return;
        }
        $rows = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)->where('applies', true)
            ->whereIn('requirement_key', array_map(fn (ResolvedRequirement $r): string => $r->key, $requirements))->get()->keyBy('requirement_key');
        foreach ($requirements as $requirement) {
            $row = $rows->get($requirement->key);
            if ($row instanceof PartnerRequirement) {
                $this->apply($partner, $row, $requirement);
            }
        }
    }

    public static function sent(Partner $partner): int
    {
        return Offer::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->whereIn('status', array_map(fn (OfferStatus $s): string => $s->value, self::SENT))->count();
    }

    private function apply(Partner $partner, PartnerRequirement $row, ResolvedRequirement $requirement): void
    {
        if ($row->status === RequirementStatus::Waived) {
            return;
        }
        $min = is_numeric($requirement->rules['min'] ?? null) ? max(1, (int) $requirement->rules['min']) : 1;
        $status = self::sent($partner) >= $min ? RequirementStatus::Passed : RequirementStatus::Missing;
        if ($row->status !== $status) {
            app(SetRequirementStatus::class)->handle($row, $status);
        }
    }
}
