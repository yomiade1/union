<?php

declare(strict_types=1);

namespace Modules\Members\Matching;

use Modules\Members\Models\MemberListRow;

/**
 * Where the matcher reads members and active lists from, so the rules can be
 * tested without a database. DatabaseMatchSource is the real one.
 */
interface MatchSource
{
    /**
     * Another member of the union (not $exceptMemberId) that is verified, retired or pending with this hash.
     */
    public function staffNoInUse(int $unionId, string $hash, ?int $exceptMemberId): bool;

    /**
     * Organisations among $organisationIds that have an active list, and the first row with the hash in each.
     *
     * @param  list<int>  $organisationIds
     * @return array{lists: list<int>, rows: array<int, MemberListRow>}
     */
    public function activeRows(array $organisationIds, string $hash): array;
}
