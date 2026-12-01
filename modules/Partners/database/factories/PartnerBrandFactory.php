<?php

declare(strict_types=1);

namespace Modules\Partners\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;

/**
 * For test data only. Not primary unless asked (primary()).
 *
 * @extends Factory<PartnerBrand>
 */
final class PartnerBrandFactory extends Factory
{
    protected $model = PartnerBrand::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company();

        return [
            'partner_id' => Partner::factory(),
            'name' => $name,
            'slug' => Str::limit(Str::slug($name), 80, ''),
            'is_primary' => false,
        ];
    }

    public function primary(): static
    {
        return $this->state(['is_primary' => true]);
    }
}
