<?php

declare(strict_types=1);

namespace Modules\Offers\Panels\Admin\Resources\OfferResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Offers\Panels\Admin\Resources\OfferResource;

/**
 * Deals to review (S5.14).
 */
final class ListOffers extends ListRecords
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'offers.admin.offers';

    protected static string $resource = OfferResource::class;

    public function getTitle(): string
    {
        return __('offers.admin.title');
    }
}
