<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerContext;

/**
 * The scope leak check every partner-owned model needs (ADR-037, THREAT-MODEL §4).
 */
trait PartnerScopeAssertions
{
    /**
     * Builds two partners A and B, makes two rows with $make($partner) for each
     * (a model that is the partner itself returns the partner twice), then checks
     * what each PartnerContext mode lets a query see: partner(A) only A's rows,
     * denied nothing, none everything.
     *
     * @param  class-string<Model>  $model
     * @param  Closure(Partner): Model  $make  makes one row owned by the partner
     */
    protected function assertCannotSeeAcrossPartners(string $model, Closure $make): void
    {
        $context = $this->app->make(PartnerContext::class);
        $context->none();

        $a = $this->partner(['trading_name' => 'Scope Pharmacy A']);
        $b = $this->partner(['trading_name' => 'Scope Pharmacy B']);

        $rows = ['a' => [], 'b' => []];
        foreach (['a' => $a, 'b' => $b] as $side => $partner) {
            for ($i = 0; $i < 2; $i++) {
                $rows[$side][] = $make($partner)->getKey();
            }
            $rows[$side] = array_values(array_unique($rows[$side]));
        }

        $made = [...$rows['a'], ...$rows['b']];
        $sorted = fn (array $ids): array => collect($ids)->sort()->values()->all();
        $keys = fn (): array => $sorted(array_intersect($model::query()->pluck((new $model)->getKeyName())->all(), $made));
        $existingOutside = $model::query()->whereKeyNot($made)->count();

        try {
            $context->partner($a);
            $this->assertSame($sorted($rows['a']), $keys(), "partner(A) must return A's rows only");
            $this->assertSame(0, $model::query()->whereKey($rows['b'])->count(), "count() under partner(A) counted B's rows");
            $this->assertNull($model::query()->find($rows['b'][0]), "find() under partner(A) found B's row");
            $this->assertNotNull($model::query()->find($rows['a'][0]), "find() under partner(A) missed A's row");
            $this->assertSame(0, $model::query()->whereNot((new $model)->qualifyColumn($model === Partner::class ? 'id' : 'partner_id'), $a->id)->count(), 'partner(A) saw a row of another partner');

            $context->partner($b);
            $this->assertSame($sorted($rows['b']), $keys(), "partner(B) must return B's rows only");

            $context->denied();
            $this->assertSame(0, $model::query()->count(), 'denied must return nothing');
            $this->assertNull($model::query()->find($rows['a'][0]), 'find() under denied found a row');

            $context->none();
            $this->assertSame(count($made) + $existingOutside, $model::query()->count(), 'none must return every row');
        } finally {
            $context->none();
        }
    }
}
