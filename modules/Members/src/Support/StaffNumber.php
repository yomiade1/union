<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use App\Support\Security\Hasher;
use Modules\Orgs\Models\Organisation;

/**
 * Staff and IPPIS numbers (ADR-030): one normal form for matching, a keyed hash
 * per union (so the same number in two unions cannot be linked) and a mask for
 * screens.
 */
final class StaffNumber
{
    public const string HASH_PURPOSE = 'staff_no:';

    public const string MASK = '•••';

    /** Values this short or shorter are masked whole. */
    public const int MASK_WHOLE_UP_TO = 4;

    /**
     * Without spaces, `-`, `/`, `.` and `_`, upper-cased; leading zeros removed when every character is a digit.
     */
    public static function normalise(string $raw): string
    {
        $value = mb_strtoupper((string) preg_replace('/[\s\-\/._]+/u', '', $raw));

        if ($value !== '' && ctype_digit($value)) {
            $value = ltrim($value, '0');

            return $value === '' ? '0' : $value;
        }

        return $value;
    }

    public static function hash(string $raw, Organisation $union): string
    {
        return Hasher::hash(self::normalise($raw), self::HASH_PURPOSE.$union->id);
    }

    /**
     * "48•••21": the first 2 and last 2 characters of the normal form; short values are masked whole.
     */
    public static function mask(string $raw): string
    {
        $value = (string) preg_replace('/[\s\-\/._]+/u', '', $raw);
        $length = mb_strlen($value);

        if ($length <= self::MASK_WHOLE_UP_TO) {
            return str_repeat('•', $length);
        }

        return mb_substr($value, 0, 2).self::MASK.mb_substr($value, -2);
    }
}
