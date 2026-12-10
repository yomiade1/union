<?php

declare(strict_types=1);

namespace Modules\Offers\Enums;

/**
 * The saving a deal gives (S5.10): a percentage (discount_bps), an amount off
 * (discount_kobo), a member price (discount_kobo, with normal_price_kobo), or
 * something free.
 */
enum DiscountType: string
{
    case Percent = 'percent';
    case Amount = 'amount';
    case FixedPrice = 'fixed_price';
    case Freebie = 'freebie';
}
