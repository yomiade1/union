<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

use Carbon\CarbonImmutable;
use Modules\Offers\Exceptions\InvalidOffer;
use Modules\Partners\Locations\HolidayHours;
use Modules\Partners\Locations\InvalidHours;
use Modules\Partners\Locations\OpeningHours;
use Modules\Partners\Models\PartnerLocation;
use Throwable;

/**
 * When a deal can be used (S5.11, OFR-02): the OpeningHours shape (day =>
 * [[from, to]] in Lagos time). Empty means whenever the shop is open. In store,
 * the shop must also be open then, and a holiday entry of the location wins
 * over its week: a shop closed for a holiday closes the deal too.
 */
final readonly class OfferSchedule
{
    private function __construct(private ?OpeningHours $hours) {}

    /**
     * @param  array<array-key, mixed>  $input
     *
     * @throws InvalidOffer schedule
     */
    public static function fromArray(array $input): self
    {
        if ($input === []) {
            return new self(null);
        }
        try {
            $hours = OpeningHours::fromArray($input);
        } catch (InvalidHours $e) {
            throw new InvalidOffer('schedule.'.$e->field, $e->reason);
        }
        if (! $hours->hasOpenDay()) {
            throw new InvalidOffer('schedule', 'no_day');
        }

        return new self($hours);
    }

    public function isEmpty(): bool
    {
        return $this->hours === null;
    }

    /**
     * @return array<string, list<array{0: string, 1: string}>>
     */
    public function toArray(): array
    {
        return $this->hours === null ? [] : array_filter($this->hours->toArray(), fn (array $spans): bool => $spans !== []);
    }

    /**
     * Whether the deal can be used at a moment: at a shop (its hours and holidays too), or online (schedule only).
     */
    public function allows(CarbonImmutable $at, ?PartnerLocation $location = null): bool
    {
        if ($location !== null && ! self::shopOpen($location, $at)) {
            return false;
        }

        return $this->hours === null || $this->hours->isOpenAt($at);
    }

    private static function shopOpen(PartnerLocation $location, CarbonImmutable $at): bool
    {
        try {
            $week = OpeningHours::fromArray($location->hours);
            $holidays = HolidayHours::fromArray($location->holiday_hours);
        } catch (Throwable) {
            return false;
        }

        return $week->isOpenAt($at, $holidays);
    }
}
