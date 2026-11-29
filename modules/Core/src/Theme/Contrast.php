<?php

declare(strict_types=1);

namespace Modules\Core\Theme;

use InvalidArgumentException;

/**
 * Contrast ratios per WCAG 2.x relative luminance.
 */
final class Contrast
{
    public static function ratio(string $hexA, string $hexB): float
    {
        $a = self::luminance($hexA);
        $b = self::luminance($hexB);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * The candidate with the highest contrast on the background (the first one on a tie).
     *
     * @param  list<string>  $candidates
     */
    public static function best(string $background, array $candidates): string
    {
        if ($candidates === []) {
            throw new InvalidArgumentException('Give at least one candidate colour.');
        }

        $best = $candidates[0];
        $bestRatio = -1.0;
        foreach ($candidates as $candidate) {
            $ratio = self::ratio($candidate, $background);
            if ($ratio > $bestRatio) {
                [$best, $bestRatio] = [$candidate, $ratio];
            }
        }

        return $best;
    }

    public static function luminance(string $hex): float
    {
        $linear = array_map(static function (int $channel): float {
            $c = $channel / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, Colour::channels($hex));

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
