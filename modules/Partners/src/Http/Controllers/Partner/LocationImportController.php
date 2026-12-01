<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Partner;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\DiscardLocationImport;
use Modules\Partners\Actions\MapLocationImport;
use Modules\Partners\Actions\SaveLocationImport;
use Modules\Partners\Actions\UploadLocationImport;
use Modules\Partners\Enums\LocationField;
use Modules\Partners\Locations\LocationMapping;
use Modules\Partners\Models\LocationImport;
use Modules\Partners\Models\Partner;
use Modules\Partners\Panels\Partner\Resources\LocationResource;
use Modules\Partners\Policies\PartnerLocationPolicy;
use Modules\Partners\Support\PartnerAccess;

/**
 * The bulk location import's plain forms (S4.21, ADR-033): upload (native
 * multipart), map, save and discard. No Livewire or JavaScript, so it works
 * under the CSP and with scripts off. Needs partners.locations.manage at the
 * tenant; an import of another partner is 404. Refusals come back to the
 * page through the session.
 */
final class LocationImportController
{
    public function store(Request $request, UploadLocationImport $upload): RedirectResponse
    {
        [$user, $partner] = $this->context($request);
        $back = redirect()->to(LocationResource::getUrl('import', panel: 'partner', tenant: $partner));

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return $back->withErrors(['file' => __('partners.locations.import.errors.file_required')])->withInput($request->only('has_header'));
        }

        try {
            $import = $upload->handle($user, $partner, $file, $request->boolean('has_header'));
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            return $back->withErrors(['file' => collect($e->errors())->flatten()->first()])->withInput($request->only('has_header'));
        }

        return redirect()->to(LocationResource::getUrl('import-map', ['import' => $import->ulid], panel: 'partner', tenant: $partner));
    }

    public function map(Request $request, MapLocationImport $map): RedirectResponse
    {
        [$user, $partner] = $this->context($request);
        $import = $this->import($request, $partner);
        $back = redirect()->to(LocationResource::getUrl('import-map', ['import' => $import->ulid], panel: 'partner', tenant: $partner));

        $chosen = $request->input('columns');
        $chosen = is_array($chosen) ? $chosen : [];
        $columns = [];
        $errors = [];
        $used = [];
        foreach (LocationField::cases() as $field) {
            $value = $chosen[$field->value] ?? null;
            $column = is_string($value) && ctype_digit($value) ? (int) $value : null;
            if ($column === null && $field->required()) {
                $errors[$field->value] = __('partners.locations.import.errors.field_required', ['field' => mb_strtolower($field->label())]);
            } elseif ($column !== null && isset($used[$column])) {
                $errors[$field->value] = __('partners.locations.import.errors.same_column');
            }
            if ($column !== null) {
                $used[$column] = true;
            }
            $columns[$field->value] = $column;
        }
        if ($errors !== []) {
            return $back->withErrors($errors)->withInput(['columns' => $columns]);
        }

        try {
            $map->handle($user, $import, new LocationMapping($columns));
        } catch (AuthorizationException) {
            abort(403);
        } catch (InvalidArgumentException) {
            return $back->withErrors(['name' => __('partners.locations.import.errors.same_column')])->withInput(['columns' => $columns]);
        } catch (ValidationException $e) {
            return $back->withErrors(['name' => collect($e->errors())->flatten()->first()]);
        } catch (LogicException) {
            return $this->finished($partner);
        }

        return redirect()->to(LocationResource::getUrl('import-preview', ['import' => $import->ulid], panel: 'partner', tenant: $partner));
    }

    public function save(Request $request, SaveLocationImport $save): RedirectResponse
    {
        [$user, $partner] = $this->context($request);
        $import = $this->import($request, $partner);

        try {
            $import = $save->handle($user, $import);
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            return redirect()->to(LocationResource::getUrl('import-preview', ['import' => $import->ulid], panel: 'partner', tenant: $partner))
                ->withErrors(['save' => collect($e->errors())->flatten()->first()]);
        } catch (LogicException) {
            return $this->finished($partner);
        }

        Notification::make()->success()->title(__('partners.locations.import.saved', [
            'created' => $import->created_count,
            'updated' => $import->updated_count,
        ]))->send();

        return redirect()->to(LocationResource::getUrl('index', panel: 'partner', tenant: $partner));
    }

    public function discard(Request $request, DiscardLocationImport $discard): RedirectResponse
    {
        [$user, $partner] = $this->context($request);
        $import = $this->import($request, $partner);

        try {
            $discard->handle($user, $import);
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            return $this->finished($partner);
        }

        Notification::make()->success()->title(__('partners.locations.import.discarded'))->send();

        return redirect()->to(LocationResource::getUrl('index', panel: 'partner', tenant: $partner));
    }

    /**
     * The signed-in person and the tenant, after the permission check.
     *
     * @return array{0: User, 1: Partner}
     */
    private function context(Request $request): array
    {
        $user = $request->user();
        $partner = Filament::getTenant();
        abort_unless($user instanceof User && $partner instanceof Partner, 404);
        abort_unless(PartnerAccess::allows($user, PartnerLocationPolicy::MANAGE, $partner), 403);

        return [$user, $partner];
    }

    private function import(Request $request, Partner $partner): LocationImport
    {
        $ulid = $request->route('import');
        $import = is_string($ulid) ? LocationImport::query()->where('partner_id', $partner->id)->where('ulid', $ulid)->first() : null;
        abort_unless($import instanceof LocationImport, 404);

        return $import;
    }

    private function finished(Partner $partner): RedirectResponse
    {
        Notification::make()->warning()->title(__('partners.locations.import.finished'))->send();

        return redirect()->to(LocationResource::getUrl('index', panel: 'partner', tenant: $partner));
    }
}
