<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources\LocationResource\Pages;

use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Modules\Partners\Actions\UploadLocationImport;
use Modules\Partners\Panels\Partner\Resources\LocationResource;

/**
 * Step 1 of the bulk location import (S4.21, PTR-04): a native multipart form
 * posted to partners.locations.import, so it works under the CSP and without
 * JavaScript (ADR-023, ADR-033). Errors come back through the session.
 */
final class ImportLocations extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.locations.import';

    protected static string $resource = LocationResource::class;

    protected string $view = 'partners::panels.partner.locations.import';

    public static function canAccess(array $parameters = []): bool
    {
        return LocationResource::mayManage();
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function getTitle(): string
    {
        return __('partners.locations.import.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $bag = session('errors');
        $errors = $bag instanceof ViewErrorBag ? $bag->getBag('default') : new MessageBag;

        return [
            'action' => route('filament.partner.partners.locations.import', ['tenant' => Filament::getTenant()]),
            'uploadErrors' => $errors,
            'hasHeader' => old('has_header', $errors->isEmpty() ? '1' : null) === '1',
            'maxMb' => UploadLocationImport::maxMb(),
            'maxRows' => UploadLocationImport::maxRows(),
        ];
    }
}
