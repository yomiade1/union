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
interface OffersAuditAction extends AuditAction {}
