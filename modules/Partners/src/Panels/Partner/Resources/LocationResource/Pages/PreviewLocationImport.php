<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources\LocationResource\Pages;

use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Modules\Core\Tabular\UnreadableTable;
use Modules\Partners\Actions\SaveLocation;
use Modules\Partners\Enums\LocationImportStatus;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Locations\LocationPreview;
use Modules\Partners\Models\LocationImport;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Panels\Partner\Resources\LocationResource;

/**
 * Step 3 of the bulk location import (S4.21): the totals ("12 new · 3
 * updates · 2 already listed · 1 with problems"), the first
 * LocationPreview::SHOW rows with their outcome and problems, and plain
 * forms to save the good rows or discard the file. The file is read once per
 * request. Only a mapped import of the tenant: an uploaded one goes to the
 * map page, a finished one to the list.
 */
final class PreviewLocationImport extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.locations.preview';

    public string $ulid = '';

    protected static string $resource = LocationResource::class;

    protected string $view = 'partners::panels.partner.locations.preview';

    public static function canAccess(array $parameters = []): bool
    {
        return LocationResource::mayManage();
    }

    public function mount(string $import): void
    {
        abort_unless(self::canAccess(), 403);
        $this->ulid = $import;
        $record = $this->import();
        if ($record->status === LocationImportStatus::Uploaded) {
            $this->redirect(LocationResource::getUrl('import-map', ['import' => $record->ulid]));
        } elseif ($record->status !== LocationImportStatus::Mapped) {
            $this->redirect(LocationResource::getUrl('index'));
        }
    }

    public function getTitle(): string
    {
        return __('partners.locations.import.preview_title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $import = $this->import();
        $bag = session('errors');
        $errors = $bag instanceof ViewErrorBag ? $bag->getBag('default') : new MessageBag;

        try {
            $preview = $import->status === LocationImportStatus::Mapped ? LocationPreview::build($import) : null;
        } catch (UnreadableTable) {
            $preview = null;
        }

        $overLimit = false;
        if ($preview !== null && $preview->totals['new'] > 0) {
            $open = PartnerLocation::query()->where('partner_id', $import->partner_id)->where('status', LocationStatus::Active->value)->count();
            $overLimit = $open + $preview->totals['new'] > SaveLocation::max();
        }

        $tenant = Filament::getTenant();

        return [
            'preview' => $preview,
            'save' => route('filament.partner.partners.locations.import.save', ['tenant' => $tenant, 'import' => $import->ulid]),
            'discard' => route('filament.partner.partners.locations.import.discard', ['tenant' => $tenant, 'import' => $import->ulid]),
            'mapUrl' => LocationResource::getUrl('import-map', ['import' => $import->ulid]),
            'restart' => LocationResource::getUrl('import'),
            'saveErrors' => $errors,
            'overLimit' => $overLimit,
            'max' => SaveLocation::max(),
        ];
    }

    private function import(): LocationImport
    {
        $import = LocationImport::query()->where('partner_id', LocationResource::tenant()->id)->where('ulid', $this->ulid)->first();
        abort_unless($import instanceof LocationImport, 404);

        return $import;
    }
}
