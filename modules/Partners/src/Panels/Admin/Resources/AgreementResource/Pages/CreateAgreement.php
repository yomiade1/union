<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Partners\Panels\Admin\Resources\AgreementResource;

final class CreateAgreement extends CreateRecord
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.agreement_edit';

    protected static string $resource = AgreementResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return __('partners.agreements.create');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return AgreementResource::save(null, $data);
    }

    protected function getRedirectUrl(): string
    {
        return AgreementResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
