<?php

declare(strict_types=1);

namespace Modules\Orgs\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Orgs\Actions\CreateOrganisation;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;

/**
 * A small tree for local smoke tests. Not called by DatabaseSeeder; never run in production.
 */
final class DemoOrganisationsSeeder extends Seeder
{
    public function run(CreateOrganisation $create): void
    {
        if (app()->isProduction() || Organisation::query()->exists()) {
            return;
        }

        $make = fn (OrganisationType $type, string $name, ?Organisation $parent = null, ?string $short = null, ?string $state = null): Organisation => $create->handle(
            'system',
            new OrganisationData(type: $type, name: $name, parent: $parent, shortName: $short, state: $state),
        );

        $federation = $make(OrganisationType::Federation, 'Demo Labour Federation', short: 'DLF');
        $health = $make(OrganisationType::Union, 'Demo Health Workers Union', $federation, 'DHWU', 'FC');
        $lagos = $make(OrganisationType::Council, 'Lagos State Council', $health, state: 'LA');
        $make(OrganisationType::Branch, 'Ikeja Branch', $lagos, state: 'LA');
        $make(OrganisationType::Branch, 'Yaba Branch', $lagos, state: 'LA');
        $kano = $make(OrganisationType::Council, 'Kano State Council', $health, state: 'KN');
        $make(OrganisationType::Branch, 'Nassarawa Branch', $kano, state: 'KN');
        $teachers = $make(OrganisationType::Union, 'Demo Teachers Union', $federation, 'DTU', 'OY');
        $make(OrganisationType::Branch, 'Ibadan North Branch', $teachers, state: 'OY');
    }
}
