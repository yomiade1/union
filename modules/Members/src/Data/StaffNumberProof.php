<?php

declare(strict_types=1);

namespace Modules\Members\Data;

use Modules\Orgs\Models\Organisation;

/**
 * What a person sends to prove membership by staff number: the union and branch
 * they chose (no branch when the union has none), the staff number as typed and
 * their names.
 */
final readonly class StaffNumberProof
{
    public function __construct(
        public Organisation $union,
        public ?Organisation $branch,
        public string $staffNumber,
        public string $firstName,
        public string $surname,
    ) {}
}
