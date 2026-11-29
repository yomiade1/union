<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

/**
 * What makes an app PIN acceptable (docs/SECURITY.md §1): 4 to 6 digits, not
 * one digit repeated and not a straight run up or down (1234, 6543).
 */
final class AppPinRules
{
    public const int MIN_LENGTH = 4;

    public const int MAX_LENGTH = 6;

    /**
     * The lang key of the problem with $pin, or null when it is fine.
     */
    public static function validate(string $pin): ?string
    {
        if (preg_match('/^[0-9]{'.self::MIN_LENGTH.','.self::MAX_LENGTH.'}$/', $pin) !== 1) {
            return 'identity.pin.errors.length';
        }

        return self::isWeak($pin) ? 'identity.pin.errors.weak' : null;
    }

    private static function isWeak(string $pin): bool
    {
        $steps = [];
        for ($i = 1, $length = strlen($pin); $i < $length; $i++) {
            $steps[(int) $pin[$i] - (int) $pin[$i - 1]] = true;
        }

        // One kind of step only: 0 (1111), +1 (1234) or -1 (6543).
        return count($steps) === 1 && in_array(array_key_first($steps), [0, 1, -1], true);
    }
}
