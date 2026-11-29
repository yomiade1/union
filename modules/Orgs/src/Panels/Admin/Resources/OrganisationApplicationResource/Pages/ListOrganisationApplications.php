<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource;

final class ListOrganisationApplications extends ListRecords
{
    protected static string $resource = OrganisationApplicationResource::class;
}
