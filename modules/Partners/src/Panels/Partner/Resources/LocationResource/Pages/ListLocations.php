<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources\LocationResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Partners\Panels\Partner\Resources\LocationResource;

/**
 * The tenant's locations. The search box is Livewire state only: the parent's
 * #[Url] on $tableSearch is dropped here, as on the union portal's lists.
 */
final class ListLocations extends ListRecords
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.locations';

    /**
     * @var ?string
     */
    public $tableSearch = '';

    protected static string $resource = LocationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('partners.locations.add')),
        ];
    }
}
