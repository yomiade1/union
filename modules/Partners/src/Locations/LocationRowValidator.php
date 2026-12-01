<?php

declare(strict_types=1);

namespace Modules\Partners\Locations;

use App\Support\Phone\PhoneNumber;
use InvalidArgumentException;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\SaveLocation;
use Modules\Partners\Enums\LocationField;
use Modules\Partners\Enums\LocationProblem;
use Modules\Partners\Enums\LocationRowOutcome;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Checks one row of a location import (S4.21) with SaveLocation's rules:
 * name 2 to 150, address 5 to 300, a state as a code or a name ("Lagos",
 * "Lagos State", "FCT", "Abuja"), LGA up to 80, a Nigerian phone, both
 * coordinates or neither inside Nigeria, a brand named like one of the
 * partner's (none means all brands), hours HoursText reads (empty allowed)
 * and a reference up to 80. Then the outcome against the partner's
 * locations: an update when the reference is one of theirs, already listed
 * when the name and address match another open location, else new. Earlier
 * rows of the same file are LocationPreview's job. The partner's brands and
 * locations are read once per validator.
 */
final class LocationRowValidator
{
    public const int REFERENCE_MAX = 80;

    /** @var array{partner: int, brands: array<string, int>, refs: array<string, int>, keys: array<string, int>}|null */
    private ?array $known = null;

    /** @var array<string, string>|null */
    private ?array $states = null;

    /**
     * @param  list<string>  $cells  the row as the file holds it
     */
    public function check(array $cells, LocationMapping $map, Partner $partner): LocationRowResult
    {
        $cell = $map->cells($cells);
        $text = fn (LocationField $field): string => self::clean($cell[$field->value] ?? null);
        $problems = [];
        $values = [];

        $name = self::squash($text(LocationField::Name));
        if (mb_strlen($name) < SaveLocation::NAME_MIN) {
            $problems[] = LocationProblem::MissingName;
        } elseif (mb_strlen($name) > SaveLocation::NAME_MAX) {
            $problems[] = LocationProblem::TooLong;
        }
        $address = self::squash($text(LocationField::Address));
        if (mb_strlen($address) < SaveLocation::ADDRESS_MIN) {
            $problems[] = LocationProblem::MissingAddress;
        } elseif (mb_strlen($address) > SaveLocation::ADDRESS_MAX) {
            $problems[] = LocationProblem::TooLong;
        }
        $state = $this->state($text(LocationField::State));
        if ($state === null) {
            $problems[] = LocationProblem::BadState;
        }
        $values += ['name' => $name, 'address' => $address, 'state' => $state];

        $lga = self::squash($text(LocationField::Lga));
        if (mb_strlen($lga) > SaveLocation::LGA_MAX) {
            $problems[] = LocationProblem::TooLong;
        } elseif ($lga !== '') {
            $values['lga'] = $lga;
        }

        $brand = self::squash($text(LocationField::Brand));
        if ($brand !== '') {
            $id = $this->known($partner)['brands'][mb_strtolower($brand)] ?? null;
            if ($id === null) {
                $problems[] = LocationProblem::UnknownBrand;
            } else {
                $values['brand_id'] = $id;
            }
        }

        $phone = $text(LocationField::Phone);
        if ($phone !== '') {
            $parsed = PhoneNumber::tryParse($phone);
            if ($parsed === null || $parsed->region() !== 'NG') {
                $problems[] = LocationProblem::BadPhone;
            } else {
                $values['phone_e164'] = $parsed->e164();
            }
        }

        $lat = $text(LocationField::Latitude);
        $lng = $text(LocationField::Longitude);
        if ($lat !== '' || $lng !== '') {
            if (self::inside($lat, SaveLocation::LAT) && self::inside($lng, SaveLocation::LNG)) {
                $values['lat'] = number_format((float) $lat, 6, '.', '');
                $values['lng'] = number_format((float) $lng, 6, '.', '');
            } else {
                $problems[] = LocationProblem::BadCoordinates;
            }
        }

        $hours = $text(LocationField::Hours);
        if ($hours !== '') {
            try {
                $values['hours'] = HoursText::parse($hours);
            } catch (InvalidArgumentException) {
                $problems[] = LocationProblem::BadHours;
            }
        }

        $reference = $text(LocationField::Reference);
        if (mb_strlen($reference) > self::REFERENCE_MAX) {
            $problems[] = LocationProblem::TooLong;
        }

        if ($problems !== [] || $state === null) {
            return LocationRowResult::problem(array_values(array_unique($problems, SORT_REGULAR)), $name, $state);
        }

        $known = $this->known($partner);
        $key = PartnerLocation::addressKey($name, $address, $state);
        $reference = $reference === '' ? null : $reference;
        $existing = $reference === null ? null : ($known['refs'][$reference] ?? null);
        $listed = $known['keys'][$key] ?? null;

        if ($existing !== null) {
            $outcome = $listed !== null && $listed !== $existing ? LocationRowOutcome::Duplicate : LocationRowOutcome::Update;
        } else {
            $outcome = $listed !== null ? LocationRowOutcome::Duplicate : LocationRowOutcome::New;
        }
        if ($outcome === LocationRowOutcome::New && $reference !== null) {
            $values['external_ref'] = $reference;
        }

        return new LocationRowResult($outcome, [], $name, $state, $reference, $key, $existing, $values);
    }

    /**
     * A state code from a code or a name: "LA", "Lagos", "Lagos State", "FCT", "Abuja".
     */
    public function state(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $code = strtoupper($value);
        if (in_array($code, NigerianStates::CODES, true)) {
            return $code;
        }

        if ($this->states === null) {
            $this->states = ['fct' => 'FC', 'abuja' => 'FC', 'fct abuja' => 'FC'];
            foreach (NigerianStates::CODES as $state) {
                foreach (array_unique([(string) __('orgs.states.'.$state, [], 'en'), NigerianStates::name($state)]) as $name) {
                    $this->states[self::stateKey($name)] = $state;
                }
            }
        }

        return $this->states[self::stateKey($value)] ?? null;
    }

    /**
     * A cell as typed, trimmed, without the apostrophe an export puts before formula-like text.
     */
    public static function clean(?string $value): string
    {
        $value = trim((string) $value);

        return preg_match("/^'[=+\\-@\t\r]/", $value) === 1 ? substr($value, 1) : $value;
    }

    private static function squash(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    private static function stateKey(string $name): string
    {
        $key = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($name)));

        return trim((string) preg_replace('/ state$/', '', $key));
    }

    /**
     * @param  array{0: float, 1: float}  $box
     */
    private static function inside(string $value, array $box): bool
    {
        return is_numeric($value) && (float) $value >= $box[0] && (float) $value <= $box[1];
    }

    /**
     * The partner's brands (lower-case name => id), every reference (=> location id) and the
     * address keys of its open locations (=> location id), read once.
     *
     * @return array{partner: int, brands: array<string, int>, refs: array<string, int>, keys: array<string, int>}
     */
    private function known(Partner $partner): array
    {
        if ($this->known !== null && $this->known['partner'] === $partner->id) {
            return $this->known;
        }

        $brands = [];
        foreach (PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)->get(['id', 'name']) as $brand) {
            $brands[mb_strtolower(self::squash($brand->name))] ??= $brand->id;
        }
        $refs = [];
        $keys = [];
        $locations = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->toBase()->get(['id', 'external_ref', 'address_key', 'status']);
        foreach ($locations as $location) {
            if (is_string($location->external_ref)) {
                $refs[$location->external_ref] = (int) $location->id;
            }
            if ($location->status === LocationStatus::Active->value) {
                $keys[(string) $location->address_key] = (int) $location->id;
            }
        }

        return $this->known = ['partner' => $partner->id, 'brands' => $brands, 'refs' => $refs, 'keys' => $keys];
    }
}
