<?php

declare(strict_types=1);

namespace Modules\Partners\Concerns;

use Modules\Partners\Scopes\PartnerScope;

/**
 * For partner-owned models: adds PartnerScope, so queries in the partner portal
 * only see the current partner's rows (ADR-037). Every model that uses it needs
 * a scope leak test (assertCannotSeeAcrossPartners).
 */
trait BelongsToPartner
{
    public static function bootBelongsToPartner(): void
    {
        static::addGlobalScope(new PartnerScope);
    }

    /**
     * The column holding the partner id.
     */
    public static function partnerScopeColumn(): string
    {
        return 'partner_id';
    }
}
