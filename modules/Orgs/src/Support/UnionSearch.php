<?php

declare(strict_types=1);

namespace Modules\Orgs\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;

/**
 * Finds the unions a person can join by name, with typos allowed (pg_trgm word
 * similarity), and lists their branches (S3.01). A union can be joined when it is
 * active, has accepted the union agreement and nothing above it is suspended.
 * Unions are a few hundred rows: the search reads them with a sequential scan.
 */
final class UnionSearch
{
    public const int LIMIT = 8;

    public const int MIN_QUERY = 2;

    /** Attribute set on each search result: its usable branch count. */
    public const string BRANCH_COUNT = 'branch_count';

    /**
     * @return Collection<int, Organisation>
     */
    public function search(string $query): Collection
    {
        $query = trim($query);
        if (mb_strlen($query) < self::MIN_QUERY) {
            return new Collection;
        }

        $threshold = self::threshold();
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query).'%';

        $unions = $this->eligible()
            ->whereRaw(
                "(word_similarity(?, name) >= ? or word_similarity(?, coalesce(short_name, '')) >= ? or name ilike ?)",
                [$query, $threshold, $query, $threshold, $like],
            )
            ->orderByRaw("greatest(word_similarity(?, name), word_similarity(?, coalesce(short_name, ''))) desc", [$query, $query])
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get();

        $this->countBranches($unions);

        return $unions;
    }

    /**
     * The union with this ulid when a person can join it.
     */
    public function find(string $ulid): ?Organisation
    {
        return $ulid === '' ? null : $this->eligible()->where('ulid', $ulid)->first();
    }

    /**
     * The union with this id when a person can still join it.
     */
    public function findById(int $id): ?Organisation
    {
        return $this->eligible()->whereKey($id)->first();
    }

    /**
     * Usable branches anywhere under the union, by name.
     *
     * @return Collection<int, Organisation>
     */
    public function branchesOf(Organisation $union): Collection
    {
        return Organisation::unscoped()
            ->where('type', OrganisationType::Branch)
            ->where('path', 'like', $union->path.'%')
            ->where('status', '!=', OrganisationStatus::Suspended)
            ->whereNotExists(fn (QueryBuilder $q) => self::suspendedAncestor($q, 'organisations'))
            ->orderBy('name')
            ->get();
    }

    /**
     * "Lagos · 2 branches", or "National · 2 branches" for a union with no state.
     */
    public function label(Organisation $union): string
    {
        if (! array_key_exists(self::BRANCH_COUNT, $union->getAttributes())) {
            $this->countBranches(new Collection([$union]));
        }
        $count = (int) $union->getAttributes()[self::BRANCH_COUNT];

        return trans_choice('members.union.meta', $count, [
            'state' => $union->state !== null ? NigerianStates::name($union->state) : __('members.union.national'),
            'count' => $count,
        ]);
    }

    /**
     * Active unions that accepted the agreement, with nothing above them suspended.
     *
     * @return Builder<Organisation>
     */
    private function eligible(): Builder
    {
        return Organisation::unscoped()
            ->where('type', OrganisationType::Union)
            ->where('status', OrganisationStatus::Active)
            ->whereNotNull('agreement_accepted_at')
            ->whereNotExists(fn (QueryBuilder $q) => self::suspendedAncestor($q, 'organisations'));
    }

    /**
     * One grouped query for the branch counts of every union given.
     *
     * @param  Collection<int, Organisation>  $unions
     */
    private function countBranches(Collection $unions): void
    {
        if ($unions->isEmpty()) {
            return;
        }

        $counts = DB::table('organisations as u')
            ->join('organisations as b', fn ($join) => $join->whereRaw("b.path like u.path || '%'"))
            ->whereIn('u.id', $unions->modelKeys())
            ->where('b.type', OrganisationType::Branch->value)
            ->where('b.status', '!=', OrganisationStatus::Suspended->value)
            ->whereNull('b.deleted_at')
            ->whereNotExists(fn (QueryBuilder $q) => self::suspendedAncestor($q, 'b'))
            ->groupBy('u.id')
            ->selectRaw('u.id as union_id, count(*) as branches')
            ->pluck('branches', 'union_id');

        foreach ($unions as $union) {
            $union->setAttribute(self::BRANCH_COUNT, (int) ($counts[$union->id] ?? 0));
        }
    }

    /**
     * Rows above $table's row (by path) that are suspended. Paths hold only digits and slashes.
     *
     * @param  'organisations'|'b'  $table
     */
    private static function suspendedAncestor(QueryBuilder $query, string $table): void
    {
        $query->selectRaw('1')
            ->from('organisations as anc')
            ->whereRaw("{$table}.path like anc.path || '%'")
            ->whereColumn('anc.id', '!=', "{$table}.id")
            ->where('anc.status', OrganisationStatus::Suspended->value);
    }

    private static function threshold(): float
    {
        $value = setting('orgs.union_search.min_similarity');

        return (is_int($value) ? $value : 30) / 100;
    }
}
