<?php

declare(strict_types=1);

namespace Modules\Offers\Panels\Partner\Resources\OfferResource\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Modules\Offers\Panels\Partner\Resources\OfferResource;

/**
 * The partner's deals (S5.12).
 */
final class ListOffers extends ListRecords
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'offers.portal.deals';

    protected static string $resource = OfferResource::class;

    public function getTitle(): string
    {
        return __('offers.portal.title');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label(__('offers.portal.create'))->url(OfferResource::getUrl('create')),
        ];
    }
}
