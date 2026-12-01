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
use Modules\Partners\Locations\InvalidHours;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Policies\PartnerPolicy;

/**
 * Adds holiday hours to a location (S4.19): closed all day, or open with
 * other hours, on a date from today to a year ahead; one entry per date, at
 * most HolidayHours::MAX. Same access as SaveLocation. Audit
 * partners.location.holiday_saved (value = the date, type closed or hours).
 */
final readonly class AddHolidayHours
{
    public function __construct(private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException `date`, `open`, `close` or `locations`
     */
    public function handle(User $actor, PartnerLocation $location, string $date, bool $closed, ?string $open = null, ?string $close = null): PartnerLocation
    {
        $partner = PartnerPolicy::owner($location->partner_id) ?? throw new LogicException('The location has no partner.');
        SaveLocation::authorise($actor, $partner);

        try {
            $holidays = HolidayHours::fromArray($location->holiday_hours)->add(trim($date), $closed, $open, $close);
        } catch (InvalidHours $e) {
            throw ValidationException::withMessages([$e->field => __('partners.locations.holiday_errors.'.$e->reason, ['max' => HolidayHours::MAX])]);
        }

        $location->forceFill(['holiday_hours' => $holidays->toArray()])->save();
        $this->audit->by($actor)->record(PartnersAuditAction::LOCATION_HOLIDAY_SAVED, $partner, meta: [
            'partner' => $partner->ulid,
            'location' => $location->ulid,
            'value' => trim($date),
            'type' => $closed ? 'closed' : 'hours',
        ]);

        return $location;
    }
}
