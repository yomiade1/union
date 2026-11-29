<?php

declare(strict_types=1);

namespace Modules\Members\Matching;

use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberList;
use Modules\Members\Models\MemberListRow;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Reads members and active lists for the matcher: three small queries at most,
 * whatever the organisation context (the matcher runs for the person).
 */
final class DatabaseMatchSource implements MatchSource
{
    public function staffNoInUse(int $unionId, string $hash, ?int $exceptMemberId): bool
    {
        return Member::query()->withoutGlobalScope(OrgScope::class)
            ->where('union_id', $unionId)
            ->where('staff_no_hash', $hash)
            ->whereIn('status', [MemberStatus::Verified, MemberStatus::Retired, MemberStatus::Pending])
            ->when($exceptMemberId !== null, fn ($query) => $query->whereKeyNot($exceptMemberId))
            ->exists();
    }

    public function activeRows(array $organisationIds, string $hash): array
    {
        /** @var array<int, int> $lists organisation id => list id */
        $lists = MemberList::query()->withoutGlobalScope(OrgScope::class)
            ->whereIn('organisation_id', $organisationIds)
            ->where('status', MemberListStatus::Active)
            ->pluck('id', 'organisation_id')->all();

        $rows = [];
        if ($lists !== []) {
            $found = MemberListRow::query()->withoutGlobalScope(OrgScope::class)
                ->whereIn('member_list_id', array_values($lists))
                ->where('staff_no_hash', $hash)
                ->orderBy('id')
                ->get();
            foreach ($found as $row) {
                $rows[$row->organisation_id] ??= $row;
            }
        }

        return ['lists' => array_map(intval(...), array_keys($lists)), 'rows' => $rows];
    }
}
