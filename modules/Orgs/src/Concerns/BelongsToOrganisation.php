<?php

declare(strict_types=1);

namespace Modules\Orgs\Concerns;

use Modules\Orgs\Scopes\OrgScope;

/**
 * For organisation-owned models: adds OrgScope, so queries only see rows of the
 * current organisation's tree (ADR-028). Every model that uses it needs a scope
 * leak test (assertCannotSeeAcrossScope).
 */
trait BelongsToOrganisation
{
    public static function bootBelongsToOrganisation(): void
    {
        static::addGlobalScope(new OrgScope);
    }

    /**
     * The column holding the organisation id.
     */
    public static function orgScopeColumn(): string
    {
        return 'organisation_id';
    }
}
