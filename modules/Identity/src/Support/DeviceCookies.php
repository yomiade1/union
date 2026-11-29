<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie as CookieJar;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The two member device cookies (ADR-026), encrypted by EncryptCookies,
 * HttpOnly, SameSite Lax, Secure when sessions are. `device` names the browser
 * for 5 years; `device_token` keeps a trusted device signed in until
 * trusted_until. Only keyed hashes of the values are stored.
 */
final class DeviceCookies
{
    public const string DEVICE = 'device';

    public const string TOKEN = 'device_token';

    public const int DEVICE_LENGTH = 40;

    public const int TOKEN_LENGTH = 64;

    private const int DEVICE_YEARS = 5;

    /** Request attribute holding a device value made during this request. */
    private const string ATTRIBUTE = 'identity.device_cookie';

    /**
     * The browser's device value. When it has none (or a broken one), a new value
     * is made and its cookie queued.
     */
    public static function device(Request $request): string
    {
        $made = $request->attributes->get(self::ATTRIBUTE);
        if (is_string($made)) {
            return $made;
        }

        $value = self::read($request, self::DEVICE, self::DEVICE_LENGTH);
        if ($value !== null) {
            return $value;
        }

        $value = Str::random(self::DEVICE_LENGTH);
        $request->attributes->set(self::ATTRIBUTE, $value);
        CookieJar::queue(self::make(self::DEVICE, $value, Carbon::now()->addYears(self::DEVICE_YEARS)));

        return $value;
    }

    /** The device value the browser sent, without making one. */
    public static function existingDevice(Request $request): ?string
    {
        return self::read($request, self::DEVICE, self::DEVICE_LENGTH);
    }

    public static function token(Request $request): ?string
    {
        return self::read($request, self::TOKEN, self::TOKEN_LENGTH);
    }

    public static function newToken(): string
    {
        return Str::random(self::TOKEN_LENGTH);
    }

    public static function queueToken(string $token, Carbon $until): void
    {
        CookieJar::queue(self::make(self::TOKEN, $token, $until));
    }

    public static function forgetToken(): void
    {
        CookieJar::queue(CookieJar::forget(self::TOKEN));
    }

    private static function make(string $name, string $value, Carbon $until): Cookie
    {
        $minutes = max(1, (int) ceil(Carbon::now()->diffInMinutes($until)));

        return CookieJar::make($name, $value, $minutes, secure: (bool) config('session.secure'), httpOnly: true, sameSite: 'lax');
    }

    private static function read(Request $request, string $name, int $length): ?string
    {
        $value = $request->cookie($name);

        return is_string($value) && strlen($value) === $length && ctype_alnum($value) ? $value : null;
    }
}
