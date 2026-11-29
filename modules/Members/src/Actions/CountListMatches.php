<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\MemberList;
use Modules\Orgs\Models\Organisation;

/**
 * How many people on a list have joined (UNI-01, UNI-03): distinct staff number
 * hashes in the list's rows that belong to a verified or retired member of the
 * same union, in one query. unmatched = valid rows - matched.
 */
final class CountListMatches
{
    public function handle(MemberList $list): void
    {
        $union = $list->organisation?->union();
        $matched = 0;

        if ($union instanceof Organisation) {
            $matched = (int) DB::table('member_list_rows')
                ->where('member_list_id', $list->id)
                ->whereExists(fn ($query) => $query->select(DB::raw(1))->from('members')
                    ->whereColumn('members.staff_no_hash', 'member_list_rows.staff_no_hash')
                    ->where('members.union_id', $union->id)
                    ->whereIn('members.status', [MemberStatus::Verified->value, MemberStatus::Retired->value]))
                ->distinct()
                ->count('staff_no_hash');
        }

        $list->forceFill(['matched' => $matched, 'unmatched' => max(0, $list->valid_count - $matched)])->save();
    }
}
