<?php

declare(strict_types=1);

namespace Modules\Offers\Support;

use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Models\Offer;

/**
 * The saving in a few words (S5.10): "15% off", "₦500 off", "₦3,500" (a
 * member price) or "Free :item".
 */
final class SavingText
{
    public static function of(Offer $offer, ?string $locale = null): string
    {
        return match ($offer->discount_type) {
            DiscountType::Percent => (string) __('offers.saving.percent', ['value' => self::percent((int) $offer->discount_bps)], $locale),
            DiscountType::Amount => (string) __('offers.saving.amount', ['value' => money((int) $offer->discount_kobo)->format($locale)], $locale),
            DiscountType::FixedPrice => money((int) $offer->discount_kobo)->format($locale),
            DiscountType::Freebie => (string) __('offers.saving.free', ['item' => $offer->text('summary', $locale) ?? $offer->title($locale)], $locale),
        };
    }

    /**
     * 1500 basis points as "15", 1250 as "12.5".
     */
    public static function percent(int $bps): string
    {
        return rtrim(rtrim(number_format($bps / 100, 2, '.', ''), '0'), '.');
    }
}
