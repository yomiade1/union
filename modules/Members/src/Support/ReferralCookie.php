<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * The `ref` cookie set by an invite link (S3.19): the referrer's code, encrypted
 * by the web group's EncryptCookies, HttpOnly, SameSite Lax, 30 days. Read once
 * when the person sends their proof, then forgotten.
 */
final class ReferralCookie
{
    public const string NAME = 'ref';

    public const int DAYS = 30;

    public static function queue(string $code): void
    {
        Cookie::queue(Cookie::make(self::NAME, $code, self::DAYS * 24 * 60, '/', null, null, true, false, 'lax'));
    }

    public static function code(Request $request): ?string
    {
        $value = $request->cookie(self::NAME);

        return is_string($value) && preg_match(\Modules\Members\Actions\EnsureReferralCode::PATTERN, $value) === 1 ? $value : null;
    }

    public static function forget(): void
    {
        Cookie::queue(Cookie::forget(self::NAME));
    }
}
