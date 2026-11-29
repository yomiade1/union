<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * Masked forms of personal data and secrets for logs, audit entries and screens.
 */
final class Mask
{
    /** Keys whose values are always masked, wherever they appear. */
    public const string SENSITIVE_KEY = '/(pass(word)?|token|secret|code|otp|pin|authori[sz]ation|cookie|staff_no|ippis|tin|account_no|bvn|nin|api_key)/i';

    /** Nigerian mobile numbers, local or international form, with or without spaces or dashes. */
    public const string PHONE = '/(\+?234[ -]?|0)[789][01]\d(?:[ -]?\d){7}/';

    public const string EMAIL = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/';

    private const string HIDDEN = '••••';

    /**
     * Hides the four digits before the last three: 08034127756 → 0803****756.
     * Spaces and dashes are dropped first: 0803 412 7756 → 0803****756.
     */
    public static function phone(string $phone): string
    {
        $phone = (string) preg_replace('/[\s-]+/', '', $phone);
        if (strlen($phone) < 8) {
            return self::HIDDEN;
        }

        return substr($phone, 0, -7).'****'.substr($phone, -3);
    }

    /**
     * Keeps the first letter and the domain: ada@example.com → a**@example.com.
     */
    public static function email(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return self::HIDDEN;
        }

        return substr($email, 0, 1).str_repeat('*', $at - 1).substr($email, $at);
    }

    public static function secret(): string
    {
        return self::HIDDEN;
    }

    public static function isSensitiveKey(string $key): bool
    {
        return preg_match(self::SENSITIVE_KEY, $key) === 1;
    }

    /**
     * Masks phone numbers and email addresses inside free text.
     */
    public static function text(string $text): string
    {
        $text = (string) preg_replace_callback(self::EMAIL, fn (array $m): string => self::email($m[0]), $text);

        return (string) preg_replace_callback(self::PHONE, fn (array $m): string => self::phone($m[0]), $text);
    }
}
