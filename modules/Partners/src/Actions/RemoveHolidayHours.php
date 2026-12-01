<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Locations\HolidayHours;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Policies\PartnerPolicy;

/**
 * Removes a location's holiday hours for one date (S4.19); nothing happens
 * when there are none. Same access as SaveLocation. Audit
 * partners.location.holiday_saved (value = the date, type removed).
 */
final readonly class RemoveHolidayHours
{
    public function __construct(private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException `locations` while the partner is in review
     */
    public function handle(User $actor, PartnerLocation $location, string $date): PartnerLocation
    {
        $partner = PartnerPolicy::owner($location->partner_id) ?? throw new LogicException('The location has no partner.');
        SaveLocation::authorise($actor, $partner);

        $holidays = HolidayHours::fromArray($location->holiday_hours);
        if ($holidays->forDate($date) === null) {
            return $location;
        }

        $location->forceFill(['holiday_hours' => $holidays->remove($date)->toArray()])->save();
        $this->audit->by($actor)->record(PartnersAuditAction::LOCATION_HOLIDAY_SAVED, $partner, meta: [
            'partner' => $partner->ulid,
            'location' => $location->ulid,
            'value' => $date,
            'type' => 'removed',
        ]);

        return $location;
    }
}
