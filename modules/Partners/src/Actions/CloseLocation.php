<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Handlers\LocationsTask;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Policies\PartnerPolicy;

/**
 * Marks a location closed (S4.19): members stop seeing it. Same access as
 * SaveLocation. Audit partners.location.closed, then the locations task is
 * refreshed (a closed location no longer counts).
 */
final readonly class CloseLocation
{
    public function __construct(
        private Audit $audit,
        private LocationsTask $task,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException `locations` while the partner is in review
     */
    public function handle(User $actor, PartnerLocation $location): PartnerLocation
    {
        $partner = PartnerPolicy::owner($location->partner_id) ?? throw new LogicException('The location has no partner.');
        SaveLocation::authorise($actor, $partner);
        if ($location->status === LocationStatus::Closed) {
            return $location;
        }

        $location->forceFill(['status' => LocationStatus::Closed])->save();
        $this->audit->by($actor)->record(PartnersAuditAction::LOCATION_CLOSED, $partner, meta: [
            'partner' => $partner->ulid,
            'location' => $location->ulid,
        ]);

        $this->task->refreshPartner($partner);

        return $location;
    }
}
