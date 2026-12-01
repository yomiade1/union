<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

/**
 * A requirement set as staff typed it (S4.08, S4.09). SaveRequirementSet checks it.
 */
final readonly class RequirementSetData
{
    /**
     * @param  array<string, mixed>  $appliesTo  types, tiers, categories, states: lists of slugs, tier values and state codes
     */
    public function __construct(
        public string $name,
        public ?string $description,
        public array $appliesTo,
        public int $priority,
        public bool $active,
    ) {}
}
