<?php

declare(strict_types=1);

namespace Modules\Partners\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\ReviewItem;

/**
 * For test data only. Real items are made by SaveReviewItem or the default items migration.
 *
 * @extends Factory<ReviewItem>
 */
final class ReviewItemFactory extends Factory
{
    protected $model = ReviewItem::class;

    public function definition(): array
    {
        return [
            'requirement_set_id' => RequirementSet::factory(),
            'key' => 'item_'.$this->faker->unique()->numerify('######'),
            'label' => ['en' => 'Checked by hand'],
            'help' => [],
            'sort' => 0,
        ];
    }
}
