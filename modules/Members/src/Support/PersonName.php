<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use RuntimeException;
use Transliterator;

/**
 * Names for matching (ADR-031): ASCII, lower case, letters with single spaces
 * and single hyphens. Close matching allows one name to be a part of the other
 * (obi, obi-nwosu) or one letter different in names of 5 letters or more.
 */
final class PersonName
{
    public const int CLOSE_MIN_LENGTH = 5;

    private static ?Transliterator $transliterator = null;

    public static function normalise(string $name): string
    {
        $ascii = self::transliterator()->transliterate($name);
        $ascii = is_string($ascii) ? $ascii : mb_strtolower($name);

        $ascii = (string) preg_replace('/[^a-z\s-]+/', '', $ascii);
        $ascii = (string) preg_replace('/\s*-[\s-]*/', '-', $ascii);
        $ascii = (string) preg_replace('/\s+/', ' ', $ascii);

        return trim($ascii, ' -');
    }

    public static function matches(string $a, string $b, bool $close): bool
    {
        $a = self::normalise($a);
        $b = self::normalise($b);

        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        if (! $close) {
            return false;
        }

        if (in_array($b, self::parts($a), true) || in_array($a, self::parts($b), true)) {
            return true;
        }

        return strlen($a) >= self::CLOSE_MIN_LENGTH && strlen($b) >= self::CLOSE_MIN_LENGTH && levenshtein($a, $b) === 1;
    }

    /**
     * @return list<string>
     */
    private static function parts(string $name): array
    {
        return array_values(array_filter(preg_split('/[\s-]+/', $name) ?: [], fn (string $part): bool => $part !== ''));
    }

    private static function transliterator(): Transliterator
    {
        return self::$transliterator ??= Transliterator::create('Any-Latin; Latin-ASCII; Lower()')
            ?? throw new RuntimeException('The intl transliterator is not available.');
    }
}
