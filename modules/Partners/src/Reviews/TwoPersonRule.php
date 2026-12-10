<?php

declare(strict_types=1);

namespace Modules\Partners\Reviews;

use Modules\Partners\Models\Partner;

/**
 * Whether approving a partner takes two people (S5.05, ADR-046): its type slug
 * is in partners.review.two_person_types, its tier in
 * partners.review.two_person_tiers, or it carries a flag in
 * partners.review.two_person_flags.
 */
final class TwoPersonRule
{
    public static function needed(Partner $partner): bool
    {
        $list = fn (string $key): array => array_values(array_filter((array) setting($key), is_string(...)));

        $partner->loadMissing('type');
        if (in_array($partner->type->slug ?? '', $list('partners.review.two_person_types'), true)) {
            return true;
        }
        if (in_array($partner->tier->value, $list('partners.review.two_person_tiers'), true)) {
            return true;
        }
        $flags = $list('partners.review.two_person_flags');
        foreach ($partner->flags as $item) {
            if (in_array($item['flag'], $flags, true)) {
                return true;
            }
        }

        return false;
    }
}
