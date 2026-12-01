<?php

declare(strict_types=1);

namespace Modules\Members\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Members\Models\MemberVerification;

/**
 * Tests pass member_id and organisation_id.
 *
 * @extends Factory<MemberVerification>
 */
final class MemberVerificationFactory extends Factory
{
    protected $model = MemberVerification::class;

    public function definition(): array
    {
        return [
            'method' => 'list_match',
            'result' => 'review',
            'reason' => 'not_on_list',
        ];
    }
}
