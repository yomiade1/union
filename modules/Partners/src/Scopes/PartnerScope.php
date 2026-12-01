<?php

declare(strict_types=1);

namespace Modules\Partners\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Modules\Partners\Support\PartnerContext;
use Modules\Partners\Support\PartnerContextMode;

/**
 * Limits partner-owned rows to the current PartnerContext (ADR-037): partner =
 * that partner's rows, denied = nothing, none = no filter. Added by
 * BelongsToPartner. It never fills partner_id: rows are created with it set.
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
final class PartnerScope implements Scope
{
    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(PartnerContext::class);
        $column = 'partner_id';
        if (method_exists($model, 'partnerScopeColumn') && is_string($own = $model->partnerScopeColumn())) {
            $column = $own;
        }
        $column = $model->qualifyColumn($column);

        match ($context->mode()) {
            PartnerContextMode::None => null,
            PartnerContextMode::Denied => $builder->whereIn($column, []),
            PartnerContextMode::Partner => $builder->where($column, $context->partnerId()),
        };
    }
}
