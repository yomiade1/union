<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Orgs\Actions\CreateOrganisation as CreateOrganisationAction;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Exceptions\InvalidOrganisationParent;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;

final class CreateOrganisation extends CreateRecord
{
    protected static string $resource = OrganisationResource::class;

    public function getTitle(): string
    {
        return __('orgs.resource.create');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $type = OrganisationResource::typeFrom($data['type'] ?? null);
        if ($type === null) {
            throw ValidationException::withMessages(['data.type' => __('validation.required', ['attribute' => mb_strtolower(__('orgs.resource.type'))])]);
        }
        $parentId = $data['parent_id'] ?? null;
        $parent = is_numeric($parentId) ? Organisation::query()->find((int) $parentId) : null;

        try {
            return app(CreateOrganisationAction::class)->handle(OrganisationResource::actor(), new OrganisationData(
                type: $type,
                name: (string) $data['name'],
                parent: $parent,
                shortName: self::text($data['short_name'] ?? null),
                slug: self::text($data['slug'] ?? null),
                state: self::text($data['state'] ?? null),
                lga: self::text($data['lga'] ?? null),
            ));
        } catch (InvalidOrganisationParent) {
            throw ValidationException::withMessages(['data.parent_id' => __('orgs.errors.parent', ['type' => mb_strtolower($type->label())])]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(array_combine(
                array_map(fn (string $key): string => 'data.'.$key, array_keys($e->errors())),
                array_values($e->errors()),
            ));
        }
    }

    public static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
