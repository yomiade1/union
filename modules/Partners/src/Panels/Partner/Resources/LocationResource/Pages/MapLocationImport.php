<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources\LocationResource\Pages;

use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Modules\Core\Media\Media;
use Modules\Core\Tabular\UnreadableTable;
use Modules\Partners\Enums\LocationField;
use Modules\Partners\Locations\LocationColumnGuesser;
use Modules\Partners\Models\LocationImport;
use Modules\Partners\Panels\Partner\Resources\LocationResource;

/**
 * Step 2 of the bulk location import (S4.21): the first rows of the file
 * (escaped) and one native select per location detail, guessed from the
 * header row (or the columns chosen before). A plain form posted to
 * partners.locations.import.map. Name, address and state are needed and a
 * column is used once. Only an uploaded or mapped import of the tenant.
 */
final class MapLocationImport extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.locations.map';

    public const int PREVIEW_ROWS = 5;

    public string $ulid = '';

    protected static string $resource = LocationResource::class;

    protected string $view = 'partners::panels.partner.locations.map';

    public static function canAccess(array $parameters = []): bool
    {
        return LocationResource::mayManage();
    }

    public function mount(string $import): void
    {
        abort_unless(self::canAccess(), 403);
        $this->ulid = $import;
        $record = $this->import();
        if (! $record->status->isOpen()) {
            $this->redirect(LocationResource::getUrl('index'));
        }
    }

    public function getTitle(): string
    {
        return __('partners.locations.import.map_title');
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
            $media = $import->media;
            if (! $media instanceof Media || $media->expires_at?->isPast() === true) {
                throw new UnreadableTable('The import file is gone.');
            }
            $preview = $import->format->reader()->preview(Storage::disk($media->disk)->path($media->path), self::PREVIEW_ROWS);
            $gone = false;
        } catch (UnreadableTable) {
            $preview = ['headers' => [], 'rows' => []];
            $gone = true;
        }

        $rows = $import->has_header ? $preview['rows'] : array_slice([$preview['headers'], ...$preview['rows']], 0, self::PREVIEW_ROWS);
        $count = max(count($preview['headers']), 0, ...array_map('count', $rows === [] ? [[]] : $rows));
        $columns = [];
        for ($i = 0; $i < $count; $i++) {
            $header = $import->has_header ? ($preview['headers'][$i] ?? '') : '';
            $columns[$i] = $header !== '' ? $header : __('partners.locations.import.column_n', ['n' => $i + 1]);
        }

        $chosen = $import->mapping ?? ($import->has_header ? LocationColumnGuesser::guess($preview['headers']) : []);
        $old = old('columns');
        $selected = [];
        foreach (LocationField::cases() as $field) {
            $value = is_array($old) ? ($old[$field->value] ?? null) : ($chosen[$field->value] ?? null);
            $selected[$field->value] = $value === null || $value === '' ? '' : (string) $value;
        }

        return [
            'action' => route('filament.partner.partners.locations.import.map', ['tenant' => Filament::getTenant(), 'import' => $import->ulid]),
            'discard' => route('filament.partner.partners.locations.import.discard', ['tenant' => Filament::getTenant(), 'import' => $import->ulid]),
            'restart' => LocationResource::getUrl('import'),
            'fields' => LocationField::cases(),
            'columns' => $columns,
            'rows' => $rows,
            'selected' => $selected,
            'mapErrors' => $errors,
            'gone' => $gone,
        ];
    }

    private function import(): LocationImport
    {
        $import = LocationImport::query()->where('partner_id', LocationResource::tenant()->id)->where('ulid', $this->ulid)->first();
        abort_unless($import instanceof LocationImport, 404);

        return $import;
    }
}
