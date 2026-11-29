<?php

declare(strict_types=1);

namespace App\Support\Security;

use RuntimeException;

/**
 * Keyed hashes for exact-match lookups on personal data (phone_hash and similar).
 * The key is HASH_KEY, kept apart from APP_KEY. See docs/SECURITY.md §7.
 */
final class Hasher
{
    private const int MIN_KEY_BYTES = 32;

    public static function hash(string $value, string $purpose): string
    {
        return hash_hmac('sha256', $purpose.'|'.self::normalise($value), self::key());
    }

    public static function normalise(string $value): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', $value));
    }

    /**
     * @throws RuntimeException when HASH_KEY is missing, not base64 or shorter than 32 bytes
     */
    public static function assertKey(): void
    {
        self::key();
    }

    private static function key(): string
    {
        $configured = config('platform.hash_key');
        if (! is_string($configured) || $configured === '') {
            throw new RuntimeException('HASH_KEY is not set.');
        }

        $encoded = str_starts_with($configured, 'base64:') ? substr($configured, 7) : $configured;
        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) < self::MIN_KEY_BYTES) {
            throw new RuntimeException('HASH_KEY must be base64 for at least '.self::MIN_KEY_BYTES.' bytes.');
        }

        return $key;
    }
}
