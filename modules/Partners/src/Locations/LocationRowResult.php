<?php

declare(strict_types=1);

namespace Modules\Partners\Locations;

use Modules\Partners\Enums\LocationProblem;
use Modules\Partners\Enums\LocationRowOutcome;

/**
 * One checked row of a location import (S4.21): its outcome, its problems
 * (only for `problem`), what the preview shows, and the columns saving
 * writes. `values` holds name, address and state always, and the other
 * columns only when the file gives them (an update leaves the rest alone).
 */
final readonly class LocationRowResult
{
    /**
     * @param  list<LocationProblem>  $problems
     * @param  array<string, mixed>  $values  partner_locations columns to write
     */
    public function __construct(
        public LocationRowOutcome $outcome,
        public array $problems,
        public string $name,
        public ?string $state,
        public ?string $reference = null,
        public ?string $addressKey = null,
        public ?int $existingId = null,
        public array $values = [],
    ) {}

    /**
     * @param  list<LocationProblem>  $problems
     */
    public static function problem(array $problems, string $name, ?string $state): self
    {
        return new self(LocationRowOutcome::Problem, $problems, $name, $state);
    }

    /**
     * The same row, skipped because an earlier row of the file has the same place or reference.
     */
    public function asDuplicate(): self
    {
        return new self(LocationRowOutcome::Duplicate, [], $this->name, $this->state, $this->reference, $this->addressKey, $this->existingId, $this->values);
    }
}
