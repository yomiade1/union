<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

/**
 * What a partner types for one of its locations (S4.19): where it is, an
 * optional brand (one of the partner's, null for all brands), and the weekly
 * hours as OpeningHours stores them (day => list of [open, close]). Checked by
 * SaveLocation.
 */
final readonly class LocationData
{
    /**
     * @param  array<array-key, mixed>  $hours  mon … sun => list of [HH:MM, HH:MM]
     */
    public function __construct(
        public string $name,
        public string $address,
        public string $state,
        public ?string $lga = null,
        public ?string $phone = null,
        public ?string $lat = null,
        public ?string $lng = null,
        public ?int $brand = null,
        public array $hours = [],
    ) {}
}
