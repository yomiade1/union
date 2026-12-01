<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;

/**
 * Set up a partner on its behalf (S4.24): CreatePartnerOnBehalf, then the
 * partner's page, where staff fill in its details and invite its owner.
 */
final class CreatePartner extends CreateRecord
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.partner_create';

    protected static string $resource = PartnerResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return __('partners.admin.partners.create');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return PartnerResource::create($data);
    }

    protected function getRedirectUrl(): string
    {
        return PartnerResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
