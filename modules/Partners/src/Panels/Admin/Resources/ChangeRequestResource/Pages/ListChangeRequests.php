<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\ChangeRequestResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Partners\Panels\Admin\Resources\ChangeRequestResource;

/**
 * Change requests (S5.07): pending first by the default filter.
 */
final class ListChangeRequests extends ListRecords
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.changes';

    protected static string $resource = ChangeRequestResource::class;

    public function getTitle(): string
    {
        return __('partners.admin.changes.title');
    }
}
