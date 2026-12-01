<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Modules\Partners\Enums\CacType;

/**
 * CAC registration numbers: one normal form ("RC123456") for lookups and duplicate checks.
 */
final class CacNumber
{
    public const int MAX_DIGITS = 8;

    /**
     * Upper case, spaces removed, and the type's prefix added when the number has none:
     * "123456" with rc becomes "RC123456".
     */
    public static function normalise(string $raw, CacType $type): string
    {
        $value = strtoupper((string) preg_replace('/\s+/u', '', $raw));

        if ($value === '' || preg_match('/^(RC|BN|IT)/', $value) === 1) {
            return $value;
        }

        return $type->prefix().$value;
    }

    /**
     * The type's prefix, then 1 to 8 digits, once normalised.
     */
    public static function valid(string $raw, CacType $type): bool
    {
        return preg_match('/^'.$type->prefix().'\d{1,'.self::MAX_DIGITS.'}$/', self::normalise($raw, $type)) === 1;
    }
}
