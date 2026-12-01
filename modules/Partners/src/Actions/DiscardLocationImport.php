<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\LocationImportStatus;
use Modules\Partners\Models\LocationImport;
use Modules\Partners\Models\Partner;
use Modules\Partners\Policies\PartnerLocationPolicy;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;

/**
 * Drops a location import before saving (S4.21): `discarded`, and its file
 * expires now (the purge removes it). Needs partners.locations.manage at the
 * partner; allowed in any partner status, so a file never waits out its 24
 * hours because the partner went into review.
 */
final readonly class DiscardLocationImport
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @throws AuthorizationException
     * @throws LogicException when the import is already saved or discarded
     */
    public function handle(User $actor, LocationImport $import): LocationImport
    {
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($import->partner_id);
        // Partner people with the permission; staff only on an assisted draft (S4.24, PARTNERS §14).
        if (! PartnerAccess::allows($actor, PartnerLocationPolicy::MANAGE, $partner) && ! SaveBusinessField::staffMay($actor, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        return $this->db->transaction(function () use ($import): LocationImport {
            $locked = LocationImport::query()->withoutGlobalScope(PartnerScope::class)->lockForUpdate()->findOrFail($import->id);
            if (! $locked->status->isOpen()) {
                throw new LogicException('The import is already finished.');
            }
            $locked->forceFill(['status' => LocationImportStatus::Discarded])->save();
            $locked->media?->expireAt(CarbonImmutable::now());

            return $import->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
