<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Modules\Identity\Models\User;
use Modules\Offers\Contracts\RedemptionStats;
use Modules\Offers\Enums\OfferAudience;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Exceptions\InvalidOffer;
use Modules\Offers\Models\Offer;
use Modules\Offers\Support\Audience;
use Modules\Offers\Support\MemberAudience;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Locations\OpeningHours;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

/**
 * "Which deals can this person see?" and "can this person use this deal here,
 * now?" (S5.11, OFR-02, OFR-03, ADR-044). visibleTo() is one indexed query:
 * live deals for members, inside their dates, of live partners (a paused
 * partner's deals are hidden), whose targeting holds the person's union, one
 * of their organisations and their state, with at least one open shop (or
 * online), and not stopped for a reached budget or total. usableBy() answers
 * with the first refusal in a fixed order.
 */
final readonly class Eligibility
{
    public function __construct(private RedemptionStats $stats) {}

    /**
     * @return Builder<Offer>
     */
    public function visibleTo(User $user, ?CarbonImmutable $at = null): Builder
    {
        $query = Offer::query()->withoutGlobalScope(PartnerScope::class)->select('offers.*');
        $audience = MemberAudience::for($user);

        return $audience === null ? $query->whereRaw('false') : self::visibleFor($query, $audience, $at ?? CarbonImmutable::now());
    }

    /**
     * @param  Builder<Offer>  $query
     * @return Builder<Offer>
     */
    public static function visibleFor(Builder $query, Audience $audience, CarbonImmutable $at): Builder
    {
        $online = array_map(fn (OfferType $t): string => $t->value, array_filter(OfferType::cases(), fn (OfferType $t): bool => $t->online()));

        return $query
            ->where('offers.status', OfferStatus::Live->value)
            ->where('offers.audience', OfferAudience::Members->value)
            ->where(fn (Builder $q) => $q->whereNull('offers.starts_at')->orWhere('offers.starts_at', '<=', $at))
            ->where(fn (Builder $q) => $q->whereNull('offers.ends_at')->orWhere('offers.ends_at', '>', $at))
            ->whereExists(fn (QueryBuilder $q) => $q->selectRaw('1')->from('partners')->whereColumn('partners.id', 'offers.partner_id')
                ->where('partners.status', PartnerStatus::Live->value)->whereNull('partners.deleted_at'))
            ->whereRaw("(jsonb_array_length(coalesce(offers.targeting->'unions', '[]'::jsonb)) = 0 or offers.targeting->'unions' @> ?::jsonb)", [json_encode([$audience->unionUlid])])
            ->whereRaw("(jsonb_array_length(coalesce(offers.targeting->'branches', '[]'::jsonb)) = 0 or jsonb_exists_any(offers.targeting->'branches', ?::text[]))", ['{'.implode(',', $audience->organisationUlids).'}'])
            ->whereRaw("(jsonb_array_length(coalesce(offers.targeting->'states', '[]'::jsonb)) = 0 or offers.targeting->'states' @> ?::jsonb)", [json_encode([$audience->state ?? ''])])
            ->whereRaw("coalesce((offers.meta->>'stopped')::boolean, false) = false")
            ->where(fn (Builder $q) => $q->whereIn('offers.type', $online)->orWhereExists(fn (QueryBuilder $l) => $l->selectRaw('1')
                ->from('partner_locations')
                ->whereColumn('partner_locations.partner_id', 'offers.partner_id')
                ->where('partner_locations.status', LocationStatus::Active->value)
                ->where(fn (QueryBuilder $w) => $w->where('offers.all_locations', true)->orWhereExists(fn (QueryBuilder $c) => $c->selectRaw('1')
                    ->from('offer_locations')->whereColumn('offer_locations.offer_id', 'offers.id')
                    ->whereColumn('offer_locations.location_id', 'partner_locations.id')))));
    }

    /**
     * Whether the person can use the deal at the shop (null online) at a moment, or the first reason not.
     */
    public function usableBy(User $user, Offer $offer, ?PartnerLocation $location, CarbonImmutable $at): UseCheck
    {
        $audience = MemberAudience::for($user);
        if ($audience === null) {
            return UseCheck::refuse(UseRefusal::NotMember);
        }
        if (! $audience->canUse) {
            return UseCheck::refuse(UseRefusal::Pending);
        }
        if (! $offer->isLive() || $offer->audience !== OfferAudience::Members || $offer->partner?->status !== PartnerStatus::Live) {
            return UseCheck::refuse(UseRefusal::NotLive);
        }
        if ($offer->starts_at !== null && $offer->starts_at->greaterThan($at)) {
            return UseCheck::refuse(UseRefusal::NotStarted);
        }
        if ($offer->ends_at !== null && $offer->ends_at->lessThanOrEqualTo($at)) {
            return UseCheck::refuse(UseRefusal::Ended);
        }
        try {
            if (! Targeting::fromArray($offer->targeting)->matches($audience)) {
                return UseCheck::refuse(UseRefusal::NotMember);
            }
        } catch (InvalidOffer) {
            return UseCheck::refuse(UseRefusal::NotLive);
        }

        if (! $offer->type->online()) {
            if ($location === null || ! $offer->locations()->whereKey($location->id)->exists()) {
                return UseCheck::refuse(UseRefusal::NotHere);
            }
        }
        try {
            $schedule = OfferSchedule::fromArray($offer->schedule);
            $limits = OfferLimits::fromArray($offer->limits);
        } catch (InvalidOffer) {
            return UseCheck::refuse(UseRefusal::NotLive);
        }
        if (! $schedule->allows($at, $offer->type->online() ? null : $location)) {
            return UseCheck::refuse(UseRefusal::ClosedNow);
        }

        return $this->limits($user, $offer, $limits, $at);
    }

    private function limits(User $user, Offer $offer, OfferLimits $limits, CarbonImmutable $at): UseCheck
    {
        if ($limits->perMember !== null && $this->stats->personUses($offer, $user, $limits->periodStart($at)) >= $limits->perMember) {
            return UseCheck::refuse(UseRefusal::MemberLimit);
        }
        if ($limits->perDay !== null && $this->stats->uses($offer, $at->setTimezone(OpeningHours::TIMEZONE)->startOfDay()) >= $limits->perDay) {
            return UseCheck::refuse(UseRefusal::DayLimit);
        }
        if ($limits->total !== null && $this->stats->uses($offer, null) >= $limits->total) {
            return UseCheck::refuse(UseRefusal::TotalLimit);
        }
        if (($offer->meta['stopped'] ?? false) === true
            || ($limits->budgetKobo !== null && $this->stats->discountKobo($offer) >= $limits->budgetKobo)) {
            return UseCheck::refuse(UseRefusal::BudgetReached);
        }

        return UseCheck::ok();
    }
}
