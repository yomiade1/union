<?php

declare(strict_types=1);

namespace Modules\Partners\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;

/**
 * For test data only: a Lagos location with no coordinates.
 *
 * @extends Factory<PartnerLocation>
 */
final class PartnerLocationFactory extends Factory
{
    protected $model = PartnerLocation::class;

    public function definition(): array
    {
        return [
            'partner_id' => Partner::factory(),
            'name' => $this->faker->unique()->streetName(),
            'address' => $this->faker->buildingNumber().' '.$this->faker->streetName().', Ikeja',
            'state' => 'LA',
        ];
    }
}
