<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource;

final class ListRequirementSets extends ListRecords
{
    protected static string $resource = RequirementSetResource::class;

    public function getTitle(): string
    {
        return __('partners.admin.requirements.title');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('partners.admin.requirements.create')),
        ];
    }
}
