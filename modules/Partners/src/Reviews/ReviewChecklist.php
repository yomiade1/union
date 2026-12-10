<?php

declare(strict_types=1);

namespace Modules\Partners\Reviews;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Partners\Models\Partner;
use Modules\Partners\Requirements\RequirementResolver;

/**
 * What reviewers check for a partner (S5.01, ADR-046): the unretired review
 * items of every set RequirementResolver matches, merged by key (highest
 * priority, then lowest set id, wins label and help), ordered by sort then key.
 * One query.
 */
final class ReviewChecklist
{
    /**
     * @return list<ResolvedReviewItem>
     */
    public static function for(Partner $partner): array
    {
        $rows = DB::table('review_items as i')
            ->join('requirement_sets as s', 's.id', '=', 'i.requirement_set_id')
            ->select('i.key', 'i.label', 'i.help', 'i.sort')
            ->whereNull('i.retired_at')
            ->where(fn (Builder $q) => RequirementResolver::whereSetMatches($q, $partner))
            ->orderByDesc('s.priority')
            ->orderBy('s.id')
            ->orderBy('i.id')
            ->get();

        $items = [];
        foreach ($rows as $row) {
            $key = (string) $row->key;
            if (isset($items[$key])) {
                continue;
            }
            $items[$key] = new ResolvedReviewItem($key, self::texts($row->label), self::texts($row->help), (int) $row->sort);
        }

        $items = array_values($items);
        usort($items, fn (ResolvedReviewItem $a, ResolvedReviewItem $b): int => [$a->sort, $a->key] <=> [$b->sort, $b->key]);

        return $items;
    }

    /**
     * @return array<string, string>
     */
    private static function texts(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $texts = [];
        foreach (is_array($decoded) ? $decoded : [] as $locale => $text) {
            if (is_string($text)) {
                $texts[(string) $locale] = $text;
            }
        }

        return $texts;
    }
}
