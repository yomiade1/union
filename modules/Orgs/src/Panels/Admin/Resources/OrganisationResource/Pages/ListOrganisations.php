<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;

final class ListOrganisations extends ListRecords
{
    protected static string $resource = OrganisationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('orgs.resource.create')),
        ];
    }
}
