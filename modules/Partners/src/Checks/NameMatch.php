<?php

declare(strict_types=1);

namespace Modules\Partners\Checks;

use Illuminate\Support\Str;
use Modules\Partners\Models\Partner;

/**
 * How close a name from a check is to a partner's name, 0–100 (S4.14,
 * ADR-040). Both names are upper-cased, made ASCII, stripped of punctuation
 * and of company words (SUFFIXES), and their words sorted; the score is the
 * larger of the similar_text percentage of the joined words and the share of
 * words in common. A name made only of company words matches nothing.
 */
final class NameMatch
{
    /** @var list<string> */
    public const array SUFFIXES = ['LIMITED', 'LTD', 'PLC', 'NIG', 'NIGERIA', 'ENTERPRISE', 'ENTERPRISES', 'COMPANY', 'CO', 'VENTURES', 'SERVICES', 'THE'];

    public static function score(string $a, string $b): int
    {
        $left = self::tokens($a);
        $right = self::tokens($b);
        if ($left === [] || $right === []) {
            return 0;
        }

        similar_text(implode(' ', $left), implode(' ', $right), $percent);
        $common = count(array_intersect(array_unique($left), array_unique($right)));
        $share = $common / max(count(array_unique($left)), count(array_unique($right))) * 100;

        return (int) round(max($percent, $share));
    }

    /**
     * The better score against the partner's legal and trading names.
     */
    public static function best(string $name, Partner $partner): int
    {
        return max(self::score($name, (string) $partner->legal_name), self::score($name, $partner->trading_name));
    }

    /**
     * @return list<string>
     */
    private static function tokens(string $name): array
    {
        $clean = (string) preg_replace('/[^A-Z0-9]+/', ' ', mb_strtoupper(Str::ascii($name)));
        $words = array_values(array_filter(explode(' ', $clean), fn (string $word): bool => $word !== '' && ! in_array($word, self::SUFFIXES, true)));
        sort($words);

        return $words;
    }
}
