<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Phone\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Changes\ChangeRules;
use Modules\Partners\Checklist\Handlers\LocationsTask;
use Modules\Partners\Data\LocationData;
use Modules\Partners\Enums\ChangeRequestStatus;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Locations\InvalidHours;
use Modules\Partners\Locations\OpeningHours;
use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Policies\PartnerLocationPolicy;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;

/**
 * Adds or changes one of a partner's locations (S4.19, PTR-04):
 * partners.locations.manage at the partner, or staff with
 * partners.partners.manage on an assisted draft only (S4.24). Allowed while the partner is editable or live
 * (PARTNERS §11: hours and new locations are instant after going live). Name
 * 2 to 150 characters, address 5 to 300, a Nigerian state, LGA up to 80, an
 * optional Nigerian phone, both coordinates or neither inside Nigeria, a brand
 * of the partner's own, and valid weekly hours. The same name and address as
 * another open location of the partner is refused; at most
 * partners.locations.max open locations. Audit partners.location.saved
 * (location ulid and the fields changed), then the locations task is
 * refreshed. For a live partner, a location in a state where it has no open
 * location is saved `pending` with a change request (S5.07); members never
 * see it until staff approve.
 */
final readonly class SaveLocation
{
    public const int NAME_MIN = 2;

    public const int NAME_MAX = 150;

    public const int ADDRESS_MIN = 5;

    public const int ADDRESS_MAX = 300;

    public const int LGA_MAX = 80;

    /** Nigeria's box, as the partner_locations_point_check constraint holds it. */
    public const array LAT = [4.0, 14.0];

    public const array LNG = [2.5, 15.0];

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private LocationsTask $task,
        private OpenChangeRequest $changes,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException when $location belongs to another partner
     * @throws ValidationException name, address, state, lga, phone, lat, lng, brand_id, hours.{day} or locations
     */
    public function handle(User $actor, Partner $partner, ?PartnerLocation $location, LocationData $data): PartnerLocation
    {
        self::authorise($actor, $partner);
        if ($location !== null && $location->partner_id !== $partner->id) {
            throw new InvalidArgumentException('The location belongs to another partner.');
        }

        $values = self::clean($partner, $data);

        $saved = $this->db->transaction(function () use ($actor, $partner, $location, $values): PartnerLocation {
            // One writer per partner at a time: the duplicate check and the limit hold.
            Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->first();
            $open = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)
                ->where('partner_id', $partner->id)->where('status', LocationStatus::Active->value);

            $key = PartnerLocation::addressKey($values['name'], $values['address'], $values['state']);
            if ((clone $open)->where('address_key', $key)->whereKeyNot($location->id ?? 0)->exists()) {
                throw ValidationException::withMessages(['name' => __('partners.locations.errors.duplicate')]);
            }
            if ($location === null && (clone $open)->count() >= self::max()) {
                throw ValidationException::withMessages(['locations' => __('partners.locations.errors.max', ['max' => self::max()])]);
            }

            $record = $location ?? new PartnerLocation;
            $before = $location === null ? [] : self::snapshot($location);
            // A live partner's location in a state where it has no open location waits for staff (S5.07, ADR-047):
            // a new location, or one moved to another state. A pending one moved back to a known state opens.
            $moved = $location === null || $location->state !== $values['state'];
            $pending = $location?->status === LocationStatus::Pending
                ? ChangeRules::newState($partner, $values['state'], $location)
                : $moved && $location?->status !== LocationStatus::Closed && ChangeRules::newState($partner, $values['state'], $location);
            if ($pending) {
                $record->forceFill(['status' => LocationStatus::Pending]);
            } elseif ($location?->status === LocationStatus::Pending) {
                $record->forceFill(['status' => LocationStatus::Active]);
                ChangeRequest::pendingFor($location)?->forceFill(['status' => ChangeRequestStatus::Withdrawn, 'decided_at' => now()])->save();
            }
            $record->forceFill(['partner_id' => $partner->id] + $values)->save();
            if ($pending) {
                $this->changes->forLocation($actor, $partner, $record);
            }

            $after = self::snapshot($record);
            $fields = array_keys(array_filter($after, fn (mixed $value, string $field): bool => $location === null || ($before[$field] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));

            $this->audit->by($actor)->record(PartnersAuditAction::LOCATION_SAVED, $partner, meta: [
                'partner' => $partner->ulid,
                'location' => $record->ulid,
                'fields' => $fields,
            ]);

            return $record;
        });

        $this->task->refreshPartner($partner, $actor->type === UserType::Staff ? $actor : null);

        return $saved;
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException `locations` while the partner is in review or closed
     */
    public static function authorise(User $actor, Partner $partner): void
    {
        // Partner people with partners.locations.manage; staff only on an assisted draft (S4.24, PARTNERS §14).
        if (! PartnerAccess::allows($actor, PartnerLocationPolicy::MANAGE, $partner) && ! SaveBusinessField::staffMay($actor, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! $partner->isEditable() && ! $partner->isLive()) {
            throw ValidationException::withMessages(['locations' => __('partners.task.read_only')]);
        }
    }

    public static function max(): int
    {
        $max = setting('partners.locations.max');

        return is_int($max) && $max > 0 ? $max : 5000;
    }

    /**
     * The columns to write, checked.
     *
     * @return array{name: string, address: string, state: string, lga: string|null, phone_e164: string|null, lat: string|null, lng: string|null, brand_id: int|null, hours: array<string, list<array{0: string, 1: string}>>}
     *
     * @throws ValidationException
     */
    private static function clean(Partner $partner, LocationData $data): array
    {
        $errors = [];
        $name = self::squash($data->name);
        if (mb_strlen($name) < self::NAME_MIN || mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = __('partners.locations.errors.name', ['min' => self::NAME_MIN, 'max' => self::NAME_MAX]);
        }
        $address = self::squash($data->address);
        if (mb_strlen($address) < self::ADDRESS_MIN || mb_strlen($address) > self::ADDRESS_MAX) {
            $errors['address'] = __('partners.locations.errors.address', ['min' => self::ADDRESS_MIN, 'max' => self::ADDRESS_MAX]);
        }
        $state = strtoupper(trim($data->state));
        if (! in_array($state, NigerianStates::CODES, true)) {
            $errors['state'] = __('partners.locations.errors.state');
        }
        $lga = self::squash((string) $data->lga);
        if (mb_strlen($lga) > self::LGA_MAX) {
            $errors['lga'] = __('partners.locations.errors.lga', ['max' => self::LGA_MAX]);
        }

        $phone = null;
        if (trim((string) $data->phone) !== '') {
            $parsed = PhoneNumber::tryParse((string) $data->phone);
            if ($parsed === null || $parsed->region() !== 'NG') {
                $errors['phone'] = __('partners.locations.errors.phone');
            } else {
                $phone = $parsed->e164();
            }
        }

        [$lat, $lng] = self::point($data->lat, $data->lng, $errors);

        $brand = $data->brand;
        if ($brand !== null && ! PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->whereKey($brand)->exists()) {
            $errors['brand_id'] = __('partners.locations.errors.brand');
        }

        $hours = [];
        try {
            $hours = OpeningHours::fromArray($data->hours)->toArray();
        } catch (InvalidHours $e) {
            $errors['hours.'.$e->field] = __('partners.locations.errors.hours.'.$e->reason);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'name' => $name,
            'address' => $address,
            'state' => $state,
            'lga' => $lga === '' ? null : $lga,
            'phone_e164' => $phone,
            'lat' => $lat,
            'lng' => $lng,
            'brand_id' => $brand,
            'hours' => $hours,
        ];
    }

    /**
     * Both coordinates or neither, each a number inside Nigeria's box, kept to 6 decimals.
     *
     * @param  array<string, mixed>  $errors
     * @return array{0: string|null, 1: string|null}
     */
    private static function point(?string $lat, ?string $lng, array &$errors): array
    {
        $lat = trim((string) $lat);
        $lng = trim((string) $lng);
        if ($lat === '' && $lng === '') {
            return [null, null];
        }
        if ($lat === '' || $lng === '') {
            $errors[$lat === '' ? 'lat' : 'lng'] = __('partners.locations.errors.pair');

            return [null, null];
        }

        $out = [];
        foreach (['lat' => [$lat, self::LAT], 'lng' => [$lng, self::LNG]] as $field => [$value, [$min, $max]]) {
            if (! is_numeric($value) || (float) $value < $min || (float) $value > $max) {
                $errors[$field] = __('partners.locations.errors.'.$field);
                $out[] = null;

                continue;
            }
            $out[] = number_format((float) $value, 6, '.', '');
        }

        return [$out[0], $out[1]];
    }

    /**
     * What the audit compares, as the columns hold them after a save.
     *
     * @return array<string, mixed>
     */
    private static function snapshot(PartnerLocation $location): array
    {
        $hours = $location->hours;
        ksort($hours);

        return [
            'name' => $location->name,
            'address' => $location->address,
            'state' => $location->state,
            'lga' => $location->lga,
            'phone' => $location->phone_e164,
            'lat' => $location->lat === null ? null : (string) $location->lat,
            'lng' => $location->lng === null ? null : (string) $location->lng,
            'brand' => $location->brand_id,
            'hours' => $hours,
        ];
    }

    private static function squash(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
