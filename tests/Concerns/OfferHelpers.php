<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Modules\Offers\Models\Offer;
use Modules\Partners\Database\Factories\PartnerFactory;
use Modules\Partners\Models\Partner;

/**
 * Deals for tests (S5.10). Later M5 slices add the cashier and code helpers.
 */
trait OfferHelpers
{
    /**
     * A deal of $partner: in-store rotating code, 15% off, category medicine, at every location, live unless $status
     * says otherwise. Attributes may name `category` by slug.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function offer(Partner $partner, array $attributes = [], string $status = 'live'): Offer
    {
        $category = $attributes['category'] ?? 'medicine';
        unset($attributes['category']);
        assert(is_string($category));

        return Offer::factory()->create([
            'partner_id' => $partner->id,
            'category_term_id' => PartnerFactory::term('offer_category', $category)->id,
            'status' => $status,
            ...$attributes,
        ])->refresh();
    }
}
