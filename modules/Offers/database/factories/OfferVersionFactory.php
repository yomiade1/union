<?php

declare(strict_types=1);

namespace Modules\Offers\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Offers\Models\Offer;
use Modules\Offers\Models\OfferVersion;

/**
 * @extends Factory<OfferVersion>
 */
final class OfferVersionFactory extends Factory
{
    protected $model = OfferVersion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'offer_id' => Offer::factory(),
            'partner_id' => fn (array $attributes): int => (int) Offer::query()->withoutGlobalScopes()->whereKey($attributes['offer_id'])->value('partner_id'),
            'version' => 1,
            'snapshot' => [],
            'status' => 'current',
        ];
    }
}
