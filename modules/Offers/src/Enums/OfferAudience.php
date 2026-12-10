<?php

declare(strict_types=1);

namespace Modules\Offers\Enums;

/**
 * Who a deal is for: members, or unions themselves (union services, UNI-08, S5.27).
 */
enum OfferAudience: string
{
    case Members = 'members';
    case Organisations = 'organisations';
}
