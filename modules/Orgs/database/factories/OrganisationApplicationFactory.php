<?php

declare(strict_types=1);

namespace Modules\Orgs\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Orgs\Enums\ApplicationStatus;
use Modules\Orgs\Models\OrganisationApplication;

/**
 * @extends Factory<OrganisationApplication>
 */
final class OrganisationApplicationFactory extends Factory
{
    protected $model = OrganisationApplication::class;

    public function definition(): array
    {
        return [
            'details' => [
                'name' => $this->faker->unique()->company().' Workers Union',
                'short_name' => null,
                'state' => 'LA',
                'members_estimate' => 5000,
                'message' => null,
            ],
            'contact_name' => $this->faker->name(),
            'contact_title' => 'General secretary',
            'contact_email' => $this->faker->unique()->safeEmail(),
            'contact_phone_e164' => null,
            'status' => ApplicationStatus::Submitted,
        ];
    }
}
