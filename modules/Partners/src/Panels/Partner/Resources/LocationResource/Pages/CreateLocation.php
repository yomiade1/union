<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources\LocationResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Partners\Panels\Partner\Resources\LocationResource;

final class CreateLocation extends CreateRecord
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.location_edit';

    protected static string $resource = LocationResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return __('partners.locations.add');
    }

    protected function fillForm(): void
    {
        $this->form->fill(LocationResource::blankState());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return LocationResource::save(null, $data);
    }

    protected function getRedirectUrl(): string
    {
        return LocationResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
