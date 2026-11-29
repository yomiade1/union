<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;

/**
 * Active staff by default.
 *
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => UserType::Staff,
            'status' => UserStatus::Active,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => ['email_verified_at' => null]);
    }

    public function member(): static
    {
        return $this->state(fn (array $attributes): array => ['type' => UserType::Member]);
    }

    public function union(): static
    {
        return $this->state(fn (array $attributes): array => ['type' => UserType::Union]);
    }

    public function invited(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => UserStatus::Invited,
            'password' => null,
            'email_verified_at' => null,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => UserStatus::Suspended]);
    }

    /**
     * With an authenticator app set up, so the admin panel does not ask for MFA setup.
     */
    public function withMfa(): static
    {
        return $this->state(fn (array $attributes): array => [
            'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
            'app_authentication_recovery_codes' => [],
        ]);
    }
}
