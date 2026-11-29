<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

use App\Support\Security\Mask;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * The only way to send a text message (ADR-025). Applies the daily cap
 * (messaging.sms.daily_cap, counted per Africa/Lagos day) and writes one log
 * line per send with a masked number and never the text.
 */
final readonly class SmsSender
{
    public const string COUNT_KEY = 'messaging:sms:count:';

    public const string TIMEZONE = 'Africa/Lagos';

    public function __construct(
        private SmsManager $manager,
        private Cache $cache,
    ) {}

    /**
     * @throws SmsNotConfigured when no usable driver is chosen
     * @throws SmsCapReached when today's cap has been reached
     */
    public function send(string $toE164, string $text, SmsRoute $route = SmsRoute::Transactional): SmsResult
    {
        $driver = $this->manager->driver();
        $cap = $this->cap();
        if ($this->countToday() >= $cap) {
            throw SmsCapReached::forToday($cap);
        }

        $result = $driver->send(new SmsMessage($toE164, $text, $route));

        if ($result->sent) {
            $key = $this->countKey();
            $this->cache->add($key, 0, Carbon::now()->addDays(2));
            $this->cache->increment($key);
        }

        $context = [
            'driver' => $driver->name(),
            'route' => $route->value,
            'to' => Mask::phone($toE164),
            'provider_ref' => $result->providerRef,
            'error' => $result->error,
        ];
        if ($result->sent) {
            Log::info('sms.sent', $context);
        } else {
            Log::warning('sms.failed', $context);
        }

        return $result;
    }

    /**
     * False when send() would throw SmsNotConfigured or SmsCapReached.
     */
    public function available(): bool
    {
        try {
            $this->manager->driver();
        } catch (SmsNotConfigured) {
            return false;
        }

        return $this->countToday() < $this->cap();
    }

    public function countToday(): int
    {
        $count = $this->cache->get($this->countKey());

        return is_numeric($count) ? (int) $count : 0;
    }

    private function cap(): int
    {
        $cap = setting('messaging.sms.daily_cap');

        return is_int($cap) ? $cap : 0;
    }

    private function countKey(): string
    {
        return self::COUNT_KEY.Carbon::now(self::TIMEZONE)->format('Y-m-d');
    }
}
