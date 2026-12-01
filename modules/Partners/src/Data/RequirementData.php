<?php

declare(strict_types=1);

namespace Modules\Partners\Data;

use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementType;

/**
 * A requirement as staff typed it (S4.08, S4.09). SaveRequirement checks it and
 * its rules (RequirementRules).
 */
final readonly class RequirementData
{
    /**
     * @param  array<string, string>  $label  locale => text (empty: the lang line)
     * @param  array<string, string>  $why  locale => text (empty: the lang line)
     * @param  array<string, mixed>  $rules
     */
    public function __construct(
        public string $key,
        public RequirementGroup $group,
        public RequirementType $type,
        public array $label,
        public array $why,
        public int $minutes,
        public bool $blocking,
        public bool $waivable,
        public bool $autoPass,
        public bool $expires,
        public ?string $helpKey,
        public array $rules,
        public int $sort,
    ) {}
}
