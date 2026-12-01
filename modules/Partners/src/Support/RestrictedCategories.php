<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

/**
 * What a partner application may not be (S4.05, PARTNERS §5): categories in
 * partners.apply.restricted_categories are refused with nothing stored; words
 * in partners.apply.restricted_words only flag the name for review.
 */
final class RestrictedCategories
{
    public static function refuses(string $categorySlug): bool
    {
        return in_array($categorySlug, self::strings(setting('partners.apply.restricted_categories')), true);
    }

    /**
     * Whether the business name holds a restricted word as a word of its own
     * (letters may not touch it: "bet" flags "Bet9ja" and "Bet Shop", not "Alphabet" or "Better").
     */
    public static function flagsName(string $name): bool
    {
        foreach (self::strings(setting('partners.apply.restricted_words')) as $word) {
            $word = trim($word);
            if ($word === '') {
                continue;
            }
            $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?!\p{L})/iu';
            if (preg_match($pattern, $name) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
