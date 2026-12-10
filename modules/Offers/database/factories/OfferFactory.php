<?php

declare(strict_types=1);

namespace Modules\Offers\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Offers\Models\Offer;
use Modules\Partners\Database\Factories\PartnerFactory;
use Modules\Partners\Models\Partner;

/**
 * @extends Factory<Offer>
 */
final class OfferFactory extends Factory
{
    protected $model = Offer::class;

    /**
     * A live in-store rotating-code deal, 15% off medicine, at every location.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'partner_id' => Partner::factory(),
            'type' => 'instore_rotating',
            'category_term_id' => fn (): int => PartnerFactory::term('offer_category', 'medicine')->id,
            'title' => ['en' => '15% off medicines'],
            'discount_type' => 'percent',
            'discount_bps' => 1500,
            'status' => 'live',
            'code_salt' => Offer::newSalt(),
        ];
    }
}
