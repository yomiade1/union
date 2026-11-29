<?php

declare(strict_types=1);

namespace Modules\Orgs\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgContext;
use Modules\Orgs\Support\OrgContextMode;

/**
 * Limits organisation-owned rows to the current OrgContext (ADR-009, ADR-028):
 * tree = the root organisation and everything under it, denied = nothing,
 * none = no filter. Added by BelongsToOrganisation.
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
final class OrgScope implements Scope
{
    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(OrgContext::class);
        $column = 'organisation_id';
        if (method_exists($model, 'orgScopeColumn') && is_string($own = $model->orgScopeColumn())) {
            $column = $own;
        }
        $column = $model->qualifyColumn($column);

        match ($context->mode()) {
            OrgContextMode::None => null,
            OrgContextMode::Denied => $builder->whereIn($column, []),
            OrgContextMode::Tree => $builder->whereIn($column, self::treeIds($context->root())),
        };
    }

    /**
     * @return Builder<Organisation>
     */
    private static function treeIds(?Organisation $root): Builder
    {
        $ids = Organisation::query()->withoutGlobalScopes()->select('id');

        return $root === null ? $ids->whereKey([]) : $ids->withinTree($root);
    }
}
