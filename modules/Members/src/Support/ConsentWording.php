<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Modules\Members\Enums\ConsentPurpose;

/**
 * The wording a person sees for each consent and its version: the first 12 hex
 * characters of the sha256 of the English line and its sub-line (after admin
 * overrides, placeholders left as written), so an edit to the wording gives a
 * new version without a setting.
 */
final class ConsentWording
{
    public const string LOCALE = 'en';

    /**
     * @return array{0: string, 1: string} lang keys of the line and its sub-line
     */
    public static function keys(ConsentPurpose $purpose): array
    {
        return match ($purpose) {
            ConsentPurpose::Payslip => ['members.verify.payslip_consent', 'members.verify.payslip_kept'],
            default => ['members.consent.'.$purpose->value, 'members.consent.'.$purpose->value.'_sub'],
        };
    }

    public static function version(ConsentPurpose $purpose): string
    {
        [$line, $sub] = self::keys($purpose);
        $text = self::english($line)."\n".self::english($sub);

        return substr(hash('sha256', $text), 0, 12);
    }

    private static function english(string $key): string
    {
        $value = trans($key, [], self::LOCALE);

        return is_string($value) ? $value : $key;
    }
}
