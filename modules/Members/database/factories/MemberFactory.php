<?php

declare(strict_types=1);

namespace Modules\Members\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Members\Models\Member;

/**
 * Tests pass user_id, organisation_id and union_id (see TestCase::joinedMember()).
 *
 * @extends Factory<Member>
 */
final class MemberFactory extends Factory
{
    protected $model = Member::class;

    public function definition(): array
    {
        return [
            'status' => 'pending',
            'surname' => $this->faker->lastName(),
        ];
    }
}
