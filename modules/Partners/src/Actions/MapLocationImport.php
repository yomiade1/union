<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\LocationImportStatus;
use Modules\Partners\Locations\LocationMapping;
use Modules\Partners\Models\LocationImport;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Saves the columns chosen for a location import (S4.21) and makes it
 * `mapped`, ready for the preview. An uploaded or mapped import only (the
 * columns can be chosen again until it is saved or discarded).
 */
final readonly class MapLocationImport
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException `locations` while the partner is in review
     * @throws LogicException when the import is saved or discarded
     */
    public function handle(User $actor, LocationImport $import, LocationMapping $mapping): LocationImport
    {
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($import->partner_id);
        SaveLocation::authorise($actor, $partner);
        if (! $import->status->isOpen()) {
            throw new LogicException('Only an uploaded or mapped import can be mapped.');
        }

        $import->forceFill(['mapping' => $mapping->toArray(), 'status' => LocationImportStatus::Mapped])->save();

        return $import;
    }
}
