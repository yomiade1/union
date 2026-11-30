<?php

declare(strict_types=1);

namespace Modules\Members\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Members\Models\DataRequest;

/**
 * Tests pass user_id. A correction request received now, due in 30 days.
 *
 * @extends Factory<DataRequest>
 */
final class DataRequestFactory extends Factory
{
    protected $model = DataRequest::class;

    public function definition(): array
    {
        return [
            'type' => 'correct',
            'status' => 'received',
            'details' => 'Please fix my surname.',
            'due_at' => now()->addDays(30),
        ];
    }
}
