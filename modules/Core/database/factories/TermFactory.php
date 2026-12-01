<?php

declare(strict_types=1);

namespace Modules\Core\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Taxonomy\Term;

/**
 * Test terms. Real default terms come from manifests through terms:sync.
 *
 * @extends Factory<Term>
 */
final class TermFactory extends Factory
{
    protected $model = Term::class;

    public function definition(): array
    {
        $slug = str_replace('-', '_', $this->faker->unique()->slug(2));

        return [
            'taxonomy' => 'tag',
            'slug' => $slug,
            'name' => ['en' => ucfirst(str_replace('_', ' ', $slug))],
            'sort' => 0,
            'active' => true,
        ];
    }
}
