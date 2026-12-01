<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Support\Security\Hasher;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Modules\Identity\Codes\CodeRefusal;
use Modules\Identity\Codes\CodeRequestRefused;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\EmailCodeNotice;

/**
 * Emails a person a code to confirm their email address (S4.06, partner
 * sign-up). Only a keyed hash of the code is kept, in the cache, with the
 * attempts so far; the plain code lives in memory and in the encrypted mail
 * job only, and is never logged or audited. Refused within
 * identity.code_resend_seconds of the last code, or past
 * identity.email_code.daily_cap codes in 24 hours.
 */
final readonly class SendEmailCode
{
    public const string KEY = 'identity:email_code:';

    public const string DAY_KEY = 'identity:email_code:day:';

    public const string HASH_PURPOSE = 'email_code:';

    private const int DAY = 86400;

    public function __construct(private Cache $cache, private RateLimiter $limiter) {}

    /**
     * @throws CodeRequestRefused
     */
    public function handle(User $user): void
    {
        $now = Carbon::now();
        $resend = self::int('identity.code_resend_seconds');

        $current = $this->cache->get(self::KEY.$user->ulid);
        if (is_array($current) && is_int($current['sent_at'] ?? null)) {
            $elapsed = $now->getTimestamp() - $current['sent_at'];
            if ($elapsed < $resend) {
                throw new CodeRequestRefused(CodeRefusal::ResendTooSoon, $resend - $elapsed);
            }
        }

        $dayKey = self::DAY_KEY.$user->ulid;
        if ($this->limiter->tooManyAttempts($dayKey, self::int('identity.email_code.daily_cap'))) {
            throw new CodeRequestRefused(CodeRefusal::DailyCapEmail);
        }

        $length = self::int('identity.code_length');
        $ttl = self::int('identity.code_ttl_minutes');
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        $this->cache->put(self::KEY.$user->ulid, [
            'hash' => Hasher::hash($code, self::HASH_PURPOSE.$user->ulid),
            'attempts' => 0,
            'sent_at' => $now->getTimestamp(),
            'expires_at' => $now->copy()->addMinutes($ttl)->getTimestamp(),
        ], $now->copy()->addMinutes($ttl));
        $this->limiter->hit($dayKey, self::DAY);

        $user->notify(new EmailCodeNotice($code, $ttl));
    }

    private static function int(string $key): int
    {
        $value = setting($key);

        return is_int($value) ? $value : 0;
    }
}
