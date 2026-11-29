<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Modules\Orgs\Actions\CreateOrganisation;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgContext;

/**
 * The scope leak check every organisation-owned model needs (ADR-028, THREAT-MODEL §4).
 */
trait OrgScopeAssertions
{
    /**
     * Builds two unions A and B, each with a council and a branch, makes rows with
     * $make($org) for each union, council and branch, then checks what each
     * OrgContext mode lets a query see: tree(A) only A's rows, tree(A's branch)
     * only that branch's, denied nothing, none everything.
     *
     * @param  class-string<Model>  $model
     * @param  Closure(Organisation): Model  $make  makes one row owned by the organisation
     */
    protected function assertCannotSeeAcrossScope(string $model, Closure $make): void
    {
        $tree = $this->organisationTree();
        $otherCouncil = $this->app->make(CreateOrganisation::class)->handle('system', new OrganisationData(
            type: OrganisationType::Council, name: 'Lagos State Wing', parent: $tree['other_union'], state: 'LA',
        ));
        $otherCouncil->forceFill(['status' => OrganisationStatus::Active])->save();

        $context = $this->app->make(OrgContext::class);
        $context->none();

        $a = ['union' => $tree['union'], 'council' => $tree['council'], 'branch' => $tree['branch']];
        $b = ['union' => $tree['other_union'], 'council' => $otherCouncil, 'branch' => $tree['other_branch']];

        $rows = ['a' => [], 'b' => []];
        foreach (['a' => $a, 'b' => $b] as $side => $orgs) {
            foreach ($orgs as $level => $org) {
                $rows[$side][$level] = $make($org)->getKey();
            }
        }

        $keys = fn (): array => $model::query()->pluck((new $model)->getKeyName())->sort()->values()->all();
        $sorted = fn (array $ids): array => collect($ids)->sort()->values()->all();
        $existingOutside = $model::query()->whereKeyNot([...array_values($rows['a']), ...array_values($rows['b'])])->count();

        try {
            $context->tree($tree['union']);
            $this->assertSame($sorted(array_values($rows['a'])), $sorted(array_intersect($keys(), [...array_values($rows['a']), ...array_values($rows['b'])])), "tree(A) must return A's rows only");
            $this->assertNotContains($rows['b']['union'], $keys(), 'tree(A) returned a row of union B');
            $this->assertSame(0, $model::query()->whereKey(array_values($rows['b']))->count(), "count() under tree(A) counted B's rows");
            $this->assertNull($model::query()->find($rows['b']['branch']), "find() under tree(A) found B's branch row");
            $this->assertNull($model::query()->find($rows['b']['union']), "find() under tree(A) found B's union row");

            $context->tree($tree['branch']);
            $this->assertSame([$rows['a']['branch']], array_values(array_intersect($keys(), [...array_values($rows['a']), ...array_values($rows['b'])])), "tree(A's branch) must return that branch's rows only");
            $this->assertNull($model::query()->find($rows['a']['union']), "a branch saw its union's row");

            $context->denied();
            $this->assertSame(0, $model::query()->count(), 'denied must return nothing');
            $this->assertNull($model::query()->find($rows['a']['branch']), 'find() under denied found a row');

            $context->none();
            $this->assertSame(6 + $existingOutside, $model::query()->count(), 'none must return every row');
        } finally {
            $context->none();
        }
    }
}
