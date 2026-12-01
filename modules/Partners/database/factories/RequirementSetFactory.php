<?php

declare(strict_types=1);

namespace Modules\Partners\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Partners\Models\RequirementSet;

/**
 * For test data only. Real sets are made by SaveRequirementSet or the default sets migration.
 *
 * @extends Factory<RequirementSet>
 */
final class RequirementSetFactory extends Factory
{
    protected $model = RequirementSet::class;

    public function definition(): array
    {
        return [
            'name' => 'Set '.$this->faker->unique()->numerify('#######'),
            'applies_to' => ['types' => [], 'tiers' => [], 'categories' => [], 'states' => []],
            'priority' => 100,
            'version' => 1,
            'active' => true,
        ];
    }
}
