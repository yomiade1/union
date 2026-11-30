<?php

declare(strict_types=1);

namespace Modules\Members\Database\Factories;

use App\Support\Phone\PhoneNumber;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Members\Models\Dependant;

/**
 * Tests pass member_id. The phone hash is of a made-up Nigerian mobile number.
 *
 * @extends Factory<Dependant>
 */
final class DependantFactory extends Factory
{
    protected $model = Dependant::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->name(),
            'phone_hash' => PhoneNumber::parse(sprintf('0803%07d', $this->faker->unique()->numberBetween(0, 9999999)))->hash(),
            'relation' => 'other',
            'status' => 'invited',
            'invited_at' => now(),
        ];
    }
}
