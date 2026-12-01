<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Partner columns a `field` requirement may ask for (S4.08). The tax number is
 * stored encrypted with its hash beside it (TaxNumber).
 */
enum PartnerField: string
{
    case LegalName = 'legal_name';
    case TradingName = 'trading_name';
    case Website = 'website';
    case OwnerName = 'owner_name';
    case OwnerRole = 'owner_role';
    case CacNo = 'cac_no';
    case Tin = 'tin';
}
