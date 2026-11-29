<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Support\Phone\PhoneNumber;
use App\Support\Security\Hasher;
use App\Support\Security\IpRange;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeRefusal;
use Modules\Identity\Codes\CodeRequestRefused;
use Modules\Identity\Codes\IssuedCode;
use Modules\Identity\Codes\WhatsAppCodeSender;
use Modules\Identity\Models\SignInCode;
use Modules\Identity\Models\User;
use Modules\Messaging\Jobs\SendSms;
use Modules\Messaging\Sms\SmsSender;

/**
 * Sends a member a sign-in code (MEM-01, docs/SECURITY.md §1). Checks the
 * region, the number type, the resend wait, the daily cap per phone, the
 * per-IP and per-range limits and the channel, in that order; the first that
 * fails throws CodeRequestRefused and nothing is stored or sent. The answer is
 * the same whether or not an account exists (SECURITY.md §4). The plain code
 * lives only in memory and in the encrypted SendSms job; it is never logged.
 */
final readonly class RequestSignInCode
{
    public const string IP_KEY = 'identity:code:ip:';

    public const string RANGE_KEY = 'identity:code:range:';

    private const int HOUR = 3600;

    private const int DAY = 86400;

    public function __construct(
        private RateLimiter $limiter,
        private SmsSender $sms,
        private WhatsAppCodeSender $whatsApp,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @throws CodeRequestRefused
     */
    public function handle(PhoneNumber $phone, string $ip, CodeChannel $channel, string $locale): IssuedCode
    {
        $now = Carbon::now();
        $resendSeconds = self::int('identity.code_resend_seconds');

        if (! in_array($phone->region(), self::regions(), true)) {
            throw new CodeRequestRefused(CodeRefusal::RegionNotAllowed);
        }
        if (! $phone->isMobile()) {
            throw new CodeRequestRefused(CodeRefusal::NotMobile);
        }

        $latest = SignInCode::query()->where('phone_hash', $phone->hash())->latest('id')->first();
        if ($latest instanceof SignInCode) {
            $elapsed = (int) $latest->created_at->diffInSeconds($now);
            if ($elapsed < $resendSeconds) {
                throw new CodeRequestRefused(CodeRefusal::ResendTooSoon, $resendSeconds - $elapsed);
            }
        }

        $today = SignInCode::query()->where('phone_hash', $phone->hash())->where('created_at', '>', $now->copy()->subDay())->count();
        if ($today >= self::int('identity.code.daily_cap_per_phone')) {
            throw new CodeRequestRefused(CodeRefusal::DailyCapPhone);
        }

        $ipKey = self::IP_KEY.$ip;
        if ($this->limiter->tooManyAttempts($ipKey, self::int('identity.code.per_ip_per_hour'))) {
            throw new CodeRequestRefused(CodeRefusal::IpLimited, max(1, $this->limiter->availableIn($ipKey)));
        }
        $rangeKey = self::RANGE_KEY.IpRange::of($ip);
        if ($this->limiter->tooManyAttempts($rangeKey, self::int('identity.code.per_ip_range_per_day'))) {
            throw new CodeRequestRefused(CodeRefusal::RangeLimited, max(1, $this->limiter->availableIn($rangeKey)));
        }

        if ($channel === CodeChannel::Sms && ! $this->sms->available()) {
            throw new CodeRequestRefused(CodeRefusal::SmsUnavailable);
        }
        if ($channel === CodeChannel::WhatsApp && (setting('identity.code.whatsapp_enabled') !== true || ! $this->whatsApp->available())) {
            throw new CodeRequestRefused(CodeRefusal::ChannelUnavailable);
        }

        $code = self::newCode(self::int('identity.code_length'));
        $ulid = (string) Str::ulid();
        $ttl = self::int('identity.code_ttl_minutes');

        $row = $this->db->connection()->transaction(function () use ($phone, $ip, $channel, $code, $ulid, $ttl, $now, $ipKey, $rangeKey): SignInCode {
            $row = new SignInCode;
            $row->ulid = $ulid;
            $row->phone_hash = $phone->hash();
            $userId = User::query()->wherePhone($phone)->value('id');
            $row->user_id = is_int($userId) ? $userId : null;
            $row->code_hash = Hasher::hash($code, SignInCode::HASH_PURPOSE.$ulid);
            $row->channel = $channel;
            $row->ip = $ip;
            $row->expires_at = $now->copy()->addMinutes($ttl);
            $row->save();

            $this->limiter->hit($ipKey, self::HOUR);
            $this->limiter->hit($rangeKey, self::DAY);

            return $row;
        });

        if ($channel === CodeChannel::Sms) {
            $text = (string) __('identity.sms.code', ['value' => $code, 'minutes' => $ttl], $locale);
            SendSms::dispatch($phone->e164(), $text)->onQueue('critical')->afterCommit();
        } elseif (! $this->whatsApp->send($phone->e164(), $code, $locale)) {
            $row->delete();
            throw new CodeRequestRefused(CodeRefusal::ChannelUnavailable);
        }

        return new IssuedCode($ulid, $row->expires_at, $row->created_at->copy()->addSeconds($resendSeconds), $channel);
    }

    /** Digits from random_int, left-padded to $length. */
    private static function newCode(int $length): string
    {
        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    /**
     * @return list<string>
     */
    private static function regions(): array
    {
        $regions = setting('identity.code.allowed_regions');

        return is_array($regions) ? array_values(array_filter($regions, is_string(...))) : [];
    }

    private static function int(string $key): int
    {
        $value = setting($key);

        return is_int($value) ? $value : 0;
    }
}
