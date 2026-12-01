<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;

/**
 * Partners (S4.24). The search box is Livewire state only: a name typed there
 * never goes into the address bar, so the parent's #[Url] on $tableSearch is
 * dropped here.
 */
final class ListPartners extends ListRecords
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.partners';

    protected static string $resource = PartnerResource::class;

    /**
     * @var ?string
     */
    public $tableSearch = '';

    public function getTitle(): string
    {
        return __('partners.admin.partners.title');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('partners.admin.partners.create')),
        ];
    }
}
