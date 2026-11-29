<?php

declare(strict_types=1);

namespace Modules\Orgs\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;

/**
 * For bulk test data only: path and depth are set from the parent after the
 * insert. Real organisations are made with CreateOrganisation.
 *
 * @extends Factory<Organisation>
 */
final class OrganisationFactory extends Factory
{
    protected $model = Organisation::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company().' Union';

        return [
            'type' => OrganisationType::Union,
            'name' => $name,
            'slug' => $this->faker->unique()->slug(3),
            'state' => 'LA',
            'status' => OrganisationStatus::Active,
            'path' => '/',
            'depth' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Organisation $organisation): void {
            $parent = $organisation->parent_id === null ? null : Organisation::query()->find($organisation->parent_id);
            $organisation->forceFill([
                'path' => ($parent->path ?? '/').$organisation->id.'/',
                'depth' => $parent === null ? 0 : $parent->depth + 1,
            ])->save();
        });
    }
}
