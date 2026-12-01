<?php

declare(strict_types=1);

namespace Modules\Partners\Audit;

use Modules\Core\Audit\AuditAction;

/**
 * Audit action names for the Partners module, `partners.<subject>.<verb>`.
 * Constants are added by the slices that write them. Before, after and meta
 * keys must avoid every substring Mask::SENSITIVE_KEY masks (M4 plan,
 * cross-cutting rules); the tax number is only ever `tax_number_set`.
 */
interface PartnersAuditAction extends AuditAction
{
    public const string PARTNER_USER_ADDED = 'partners.partner_user.added';

    public const string PARTNER_APPLIED = 'partners.partner.applied';

    public const string PARTNER_PHONE_CONFIRMED = 'partners.partner.phone_confirmed';
}
