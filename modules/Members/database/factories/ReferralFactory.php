<?php

declare(strict_types=1);

namespace Modules\Members\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Identity\Models\User;
use Modules\Members\Models\Referral;

/**
 * Tests pass referrer_member_id. The referred person is a new user.
 *
 * @extends Factory<Referral>
 */
final class ReferralFactory extends Factory
{
    protected $model = Referral::class;

    public function definition(): array
    {
        return [
            'referred_user_id' => User::factory(),
            'status' => 'joined',
            'reward_kobo' => 20000,
        ];
    }
}
