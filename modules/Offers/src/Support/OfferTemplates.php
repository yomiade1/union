<?php

declare(strict_types=1);

namespace Modules\Offers\Support;

/**
 * Deal templates per category (S5.12, PARTNERS §5 Stage 3): a starting title,
 * category and saving the partner then changes. Names under
 * offers.builder.templates.*.
 */
final class OfferTemplates
{
    public const string BLANK = 'blank';

    /** @var array<string, array{category: string, discount_type: string, discount_bps?: int, discount_kobo?: int, min_spend_kobo?: int}> */
    public const array ALL = [
        'medicine' => ['category' => 'medicine', 'discount_type' => 'percent', 'discount_bps' => 1500],
        'transport' => ['category' => 'transport', 'discount_type' => 'amount', 'discount_kobo' => 50000],
        'food' => ['category' => 'food', 'discount_type' => 'percent', 'discount_bps' => 1000, 'min_spend_kobo' => 500000],
        'school' => ['category' => 'school', 'discount_type' => 'percent', 'discount_bps' => 2000],
        self::BLANK => ['category' => 'other', 'discount_type' => 'percent', 'discount_bps' => 1000],
    ];

    /**
     * Template key => name, for the template choice.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (array_keys(self::ALL) as $key) {
            $options[$key] = (string) __('offers.builder.templates.'.$key);
        }

        return $options;
    }
}
