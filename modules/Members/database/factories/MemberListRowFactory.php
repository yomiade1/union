<?php

declare(strict_types=1);

namespace Modules\Members\Database\Factories;

use App\Support\Security\Hasher;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Members\Models\MemberListRow;

/**
 * Tests pass member_list_id and organisation_id.
 *
 * @extends Factory<MemberListRow>
 */
final class MemberListRowFactory extends Factory
{
    protected $model = MemberListRow::class;

    public function definition(): array
    {
        $surname = $this->faker->lastName();

        return [
            'row_number' => $this->faker->numberBetween(2, 5000),
            'staff_no_hash' => Hasher::hash((string) $this->faker->unique()->numberBetween(10000, 99999), 'staff_no:test'),
            'surname_norm' => mb_strtolower($surname),
            'retired' => false,
            'raw' => ['surname' => $surname],
        ];
    }
}
