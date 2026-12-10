<?php

declare(strict_types=1);

namespace Modules\Offers\Audit;

use Modules\Core\Audit\AuditAction;

/**
 * Audit action names for the Offers module, `offers.<subject>.<verb>`.
 * Constants are added by the slices that write them. Before, after and meta
 * keys must avoid every substring Mask::SENSITIVE_KEY masks (M5 plan, "Names
 * used across slices"); codes are never audited.
 */
interface OffersAuditAction extends AuditAction
{
    /** A partner started a deal (S5.12). */
    public const string OFFER_CREATED = 'offers.offer.created';

    /** A field of a draft deal changed (S5.12): at most once a minute per field and person. */
    public const string OFFER_UPDATED = 'offers.offer.updated';

    /** A deal was sent for review (S5.12). */
    public const string OFFER_SENT = 'offers.offer.sent';

    /** A deal was paused, resumed, ended or copied (S5.12). */
    public const string OFFER_PAUSED = 'offers.offer.paused';

    public const string OFFER_RESUMED = 'offers.offer.resumed';

    public const string OFFER_ENDED = 'offers.offer.ended';

    public const string OFFER_DUPLICATED = 'offers.offer.duplicated';
}
