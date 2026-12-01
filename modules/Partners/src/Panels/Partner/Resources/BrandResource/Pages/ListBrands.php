<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources\BrandResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Partners\Panels\Partner\Resources\BrandResource;

final class ListBrands extends ListRecords
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.brands';

    protected static string $resource = BrandResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('partners.brands.add')),
        ];
    }
}
