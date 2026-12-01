<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Orgs\Actions\UpdateOrganisation;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;

/**
 * Name, short name, web name, state and LGA. Type and parent are shown read-only (ADR-027).
 */
final class EditOrganisation extends EditRecord
{
    use KeepsRecordOutOfSnapshot;

    protected static string $resource = OrganisationResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof Organisation) {
            throw new LogicException('Expected an organisation.');
        }

        try {
            return app(UpdateOrganisation::class)->handle(OrganisationResource::actor(), $record, new OrganisationData(
                type: $record->type,
                name: (string) $data['name'],
                shortName: CreateOrganisation::text($data['short_name'] ?? null),
                slug: CreateOrganisation::text($data['slug'] ?? null),
                state: CreateOrganisation::text($data['state'] ?? null),
                lga: CreateOrganisation::text($data['lga'] ?? null),
            ));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(array_combine(
                array_map(fn (string $key): string => 'data.'.$key, array_keys($e->errors())),
                array_values($e->errors()),
            ));
        }
    }
}
