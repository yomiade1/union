<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources\BrandResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Partners\Panels\Partner\Resources\BrandResource;

final class CreateBrand extends CreateRecord
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.brand_edit';

    protected static string $resource = BrandResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return __('partners.brands.add');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return BrandResource::save(null, $data);
    }

    protected function getRedirectUrl(): string
    {
        $record = $this->getRecord();

        return BrandResource::getUrl('edit', ['record' => $record]);
    }
}
