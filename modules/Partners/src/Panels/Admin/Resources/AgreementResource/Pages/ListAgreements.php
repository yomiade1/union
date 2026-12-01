<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\AgreementResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Partners\Panels\Admin\Resources\AgreementResource;

final class ListAgreements extends ListRecords
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.agreements';

    protected static string $resource = AgreementResource::class;

    public function getTitle(): string
    {
        return __('partners.agreements.title');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('partners.agreements.create')),
        ];
    }
}
