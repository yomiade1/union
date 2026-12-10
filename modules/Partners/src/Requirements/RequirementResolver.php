<?php

declare(strict_types=1);

namespace Modules\Partners\Requirements;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use stdClass;

/**
 * What a partner must provide (S4.08, ADR-039): the unretired requirements of
 * every active set whose non-empty applies_to lists all hold the partner's
 * type slug, tier, category slug and state, merged by key (highest priority,
 * then lowest set id, wins), ordered by group then sort. One query.
 */
final readonly class RequirementResolver
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<ResolvedRequirement>
     */
    public function for(Partner $partner): array
    {
        $rows = $this->db->table('requirements as r')
            ->join('requirement_sets as s', 's.id', '=', 'r.requirement_set_id')
            ->select('r.*', 's.priority as set_priority')
            ->where(fn (Builder $q) => self::whereSetMatches($q, $partner))
            ->whereNull('r.retired_at')
            ->orderByDesc('s.priority')
            ->orderBy('s.id')
            ->orderBy('r.id')
            ->get();

        /** @var array<string, array{row: stdClass, blocking: bool, created: CarbonImmutable}> $merged */
        $merged = [];
        foreach ($rows as $row) {
            $key = (string) $row->key;
            $createdAt = CarbonImmutable::parse((string) $row->created_at);
            if (! isset($merged[$key])) {
                $merged[$key] = ['row' => $row, 'blocking' => (bool) $row->blocking, 'created' => $createdAt];

                continue;
            }
            $merged[$key]['blocking'] = $merged[$key]['blocking'] || (bool) $row->blocking;
            if ($createdAt->lt($merged[$key]['created'])) {
                $merged[$key]['created'] = $createdAt;
            }
        }

        $resolved = [];
        foreach ($merged as $key => $item) {
            $row = $item['row'];
            $resolved[] = new ResolvedRequirement(
                key: $key,
                requirementId: (int) $row->id,
                type: RequirementType::from((string) $row->type),
                group: RequirementGroup::from((string) $row->group),
                labels: self::texts($row->label),
                whys: self::texts($row->why),
                minutes: (int) $row->minutes,
                blocking: $item['blocking'],
                waivable: (bool) $row->waivable,
                autoPass: (bool) $row->auto_pass,
                expires: (bool) $row->expires,
                helpKey: $row->help_key === null ? null : (string) $row->help_key,
                rules: self::json($row->rules),
                sort: (int) $row->sort,
                createdAt: $item['created'],
            );
        }

        usort($resolved, fn (ResolvedRequirement $a, ResolvedRequirement $b): int => [$a->group->order(), $a->sort, $a->key] <=> [$b->group->order(), $b->sort, $b->key]);

        return $resolved;
    }

    /**
     * Limits a query joined to requirement_sets as `s` to the active sets that
     * match the partner: each applies_to list is empty (any) or holds the
     * partner's value. Also used by ReviewChecklist (S5.01).
     */
    public static function whereSetMatches(Builder $query, Partner $partner): Builder
    {
        return $query->where('s.active', true)
            ->whereRaw("(jsonb_array_length(s.applies_to->'types') = 0 or s.applies_to->'types' @> jsonb_build_array((select slug from terms where id = ?)))", [$partner->type_term_id])
            ->whereRaw("(jsonb_array_length(s.applies_to->'tiers') = 0 or s.applies_to->'tiers' @> jsonb_build_array(?::text))", [$partner->tier->value])
            ->whereRaw("(jsonb_array_length(s.applies_to->'categories') = 0 or s.applies_to->'categories' @> jsonb_build_array((select slug from terms where id = ?)))", [$partner->category_term_id])
            ->whereRaw("(jsonb_array_length(s.applies_to->'states') = 0 or s.applies_to->'states' @> jsonb_build_array(?::text))", [$partner->state]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        /** @var array<string, mixed> */
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, string>
     */
    private static function texts(mixed $value): array
    {
        $texts = [];
        foreach (self::json($value) as $locale => $text) {
            if (is_string($text)) {
                $texts[(string) $locale] = $text;
            }
        }

        return $texts;
    }
}
