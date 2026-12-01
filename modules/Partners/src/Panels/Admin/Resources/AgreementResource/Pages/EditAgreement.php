<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Panels\Admin\Resources\AgreementResource;

/**
 * A draft agreement version (a published one is never edited: 403).
 */
final class EditAgreement extends EditRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.agreement_edit';

    protected static string $resource = AgreementResource::class;

    public function getTitle(): string
    {
        return __('partners.agreements.edit_title', ['version' => $this->agreement()->version]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return AgreementResource::formState($this->agreement());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof Agreement) {
            throw new LogicException('Expected an agreement.');
        }

        return AgreementResource::save($record, $data);
    }

    protected function getRedirectUrl(): string
    {
        return AgreementResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function agreement(): Agreement
    {
        $record = $this->getRecord();
        if (! $record instanceof Agreement) {
            throw new LogicException('Expected an agreement.');
        }

        return $record;
    }
}
