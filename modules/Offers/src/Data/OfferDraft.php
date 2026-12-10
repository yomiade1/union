<?php

declare(strict_types=1);

namespace Modules\Offers\Data;

use Carbon\CarbonImmutable;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Models\Offer;

/**
 * A deal as the builder holds it, before or after saving (S5.11): what the
 * guardrails and the cost estimator read.
 */
final readonly class OfferDraft
{
    /**
     * @param  array<string, string>  $title
     * @param  array<string, string>  $summary
     * @param  array<string, string>  $terms
     * @param  array<string, string>  $exclusions
     */
    public function __construct(
        public OfferType $type,
        public string $category,
        public array $title,
        public DiscountType $discountType,
        public ?int $discountBps = null,
        public ?int $discountKobo = null,
        public ?int $maxDiscountKobo = null,
        public ?int $minSpendKobo = null,
        public ?int $normalPriceKobo = null,
        public array $summary = [],
        public array $terms = [],
        public array $exclusions = [],
        public ?CarbonImmutable $startsAt = null,
        public ?CarbonImmutable $endsAt = null,
        public ?int $estimateSpendKobo = null,
        public ?int $categoryTermId = null,
    ) {}

    public static function fromOffer(Offer $offer): self
    {
        return new self(
            type: $offer->type,
            category: (string) ($offer->relationLoaded('category') ? ($offer->category->slug ?? '') : $offer->category()->value('slug')),
            title: $offer->title,
            discountType: $offer->discount_type,
            discountBps: $offer->discount_bps,
            discountKobo: $offer->discount_kobo,
            maxDiscountKobo: $offer->max_discount_kobo,
            minSpendKobo: $offer->min_spend_kobo,
            normalPriceKobo: $offer->normal_price_kobo,
            summary: $offer->summary,
            terms: $offer->terms,
            exclusions: $offer->exclusions,
            startsAt: $offer->starts_at,
            endsAt: $offer->ends_at,
            estimateSpendKobo: $offer->estimate_spend_kobo,
            categoryTermId: $offer->category_term_id,
        );
    }
}
