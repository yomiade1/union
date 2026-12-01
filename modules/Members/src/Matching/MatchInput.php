<?php

declare(strict_types=1);

namespace Modules\Members\Matching;

use Modules\Orgs\Models\Organisation;

/**
 * What a person sent, for the matcher: their union, their own organisation (a
 * branch, or the union), the staff number hash for the union and their names.
 */
final readonly class MatchInput
{
    public function __construct(
        public Organisation $union,
        public Organisation $organisation,
        public string $staffNoHash,
        public string $surname,
        public ?string $firstName,
        public ?int $memberId,
    ) {}

    /**
     * The organisation and each level above it up to the union, nearest first.
     *
     * @return list<int>
     */
    public function chain(): array
    {
        $chain = [];
        foreach (array_reverse([...$this->organisation->ancestorIds(), $this->organisation->id]) as $id) {
            $chain[] = $id;
            if ($id === $this->union->id) {
                break;
            }
        }

        return $chain;
    }
}
