<?php

declare(strict_types=1);

namespace Modules\Core\Theme;

use InvalidArgumentException;

/**
 * Six-digit hex colours (#RRGGBB) for the theme compiler.
 */
final class Colour
{
    public static function isHex(string $hex): bool
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) === 1;
    }

    /**
     * Mixes two colours channel by channel: $weight is the share of $withHex (0 to 1).
     */
    public static function mix(string $hex, string $withHex, float $weight): string
    {
        if ($weight < 0.0 || $weight > 1.0) {
            throw new InvalidArgumentException('The mix weight must be between 0 and 1.');
        }

        $from = self::channels($hex);
        $to = self::channels($withHex);
        $out = '#';
        foreach ([0, 1, 2] as $i) {
            $out .= sprintf('%02X', (int) round($from[$i] + ($to[$i] - $from[$i]) * $weight));
        }

        return $out;
    }

    /**
     * @return array{0: int, 1: int, 2: int} red, green and blue, 0 to 255
     */
    public static function channels(string $hex): array
    {
        if (! self::isHex($hex)) {
            throw new InvalidArgumentException("[{$hex}] is not a colour like #14213D.");
        }

        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    public static function normalise(string $hex): string
    {
        self::channels($hex);

        return strtoupper($hex);
    }
}
