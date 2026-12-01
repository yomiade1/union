<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource;

/**
 * Who the set applies to, its priority and whether it is active; its
 * requirements below (RequirementsRelationManager).
 */
final class EditRequirementSet extends EditRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.requirements.edit';

    protected static string $resource = RequirementSetResource::class;

    public function getTitle(): string
    {
        return __('partners.admin.requirements.edit_title', ['name' => $this->set()->name]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('history')->label(__('partners.admin.requirements.history'))->color('gray')
                ->icon(Heroicon::OutlinedClock)
                ->url(fn (): string => RequirementSetResource::getUrl('history', ['record' => $this->set()])),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return RequirementSetResource::formState($this->set());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof RequirementSet) {
            throw new LogicException('Expected a requirement set.');
        }

        return RequirementSetResource::save($record, $data);
    }

    private function set(): RequirementSet
    {
        $record = $this->getRecord();
        if (! $record instanceof RequirementSet) {
            throw new LogicException('Expected a requirement set.');
        }

        return $record;
    }
}
