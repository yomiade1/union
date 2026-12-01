<?php

declare(strict_types=1);

namespace Modules\Partners\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;

/**
 * For test data only: a blocking text question in the business group unless told otherwise.
 *
 * @extends Factory<Requirement>
 */
final class RequirementFactory extends Factory
{
    protected $model = Requirement::class;

    public function definition(): array
    {
        return [
            'requirement_set_id' => RequirementSet::factory(),
            'key' => 'req_'.$this->faker->unique()->numerify('######'),
            'group' => 'business',
            'type' => 'question',
            'label' => [],
            'why' => [],
            'minutes' => 2,
            'blocking' => true,
            'rules' => ['kind' => 'text'],
            'sort' => 0,
        ];
    }
}
