<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use App\Support\Security\Hasher;

/**
 * Tax identification numbers (ADR-037): digits only for matching, a keyed hash
 * for duplicate checks and a mask for screens. The number itself is stored
 * encrypted on the partner and never written to logs or audit rows
 * (`tax_number_set` only).
 */
final class TaxNumber
{
    public const string HASH_PURPOSE = 'partner_tin';

    public const string MASK = '•••';

    public const int MIN_DIGITS = 8;

    public const int MAX_DIGITS = 14;

    /**
     * Digits only: "12345678-0001" becomes "123456780001".
     */
    public static function normalise(string $raw): string
    {
        return (string) preg_replace('/\D+/', '', $raw);
    }

    /**
     * 8 to 14 digits once normalised, and nothing but digits, spaces and dashes typed.
     */
    public static function valid(string $raw): bool
    {
        if (preg_match('/^[\d\s-]+$/', $raw) !== 1) {
            return false;
        }

        $length = strlen(self::normalise($raw));

        return $length >= self::MIN_DIGITS && $length <= self::MAX_DIGITS;
    }

    public static function hash(string $raw): string
    {
        return Hasher::hash(self::normalise($raw), self::HASH_PURPOSE);
    }

    /**
     * "1234•••78": the first 4 and last 2 digits.
     */
    public static function mask(string $raw): string
    {
        $digits = self::normalise($raw);

        if (strlen($digits) <= 6) {
            return str_repeat('•', strlen($digits));
        }

        return substr($digits, 0, 4).self::MASK.substr($digits, -2);
    }
}
