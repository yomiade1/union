<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

use App\Support\Security\Mask;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Messaging\Notifications\SmsDailyCapReached;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Throwable;

/**
 * The only way to send a text message (ADR-025). Applies the daily cap
 * (messaging.sms.daily_cap, counted per Africa/Lagos day) and writes one log
 * line per send with a masked number and never the text. The first refusal of
 * a day for the cap tells staff who see system health (SmsDailyCapReached).
 */
final readonly class SmsSender
{
    public const string COUNT_KEY = 'messaging:sms:count:';

    public const string CAP_NOTIFIED_KEY = 'messaging:sms:cap_notified:';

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
            $this->notifyCapReached($cap);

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

    /**
     * Once a day: the first refusal for the cap tells active staff with core.health.view.
     */
    private function notifyCapReached(int $cap): void
    {
        try {
            if (! $this->cache->add(self::CAP_NOTIFIED_KEY.$this->today(), true, Carbon::now()->addDays(2))) {
                return;
            }

            $recipients = User::permission('core.health.view')
                ->where('type', UserType::Staff)
                ->where('status', UserStatus::Active)
                ->get();
            Notification::send($recipients, new SmsDailyCapReached($cap));
        } catch (PermissionDoesNotExist) {
            // No permissions synced yet: nobody to tell.
        } catch (Throwable $e) {
            // The notice must never stop the refusal itself.
            report($e);
        }
    }

    private function cap(): int
    {
        $cap = setting('messaging.sms.daily_cap');

        return is_int($cap) ? $cap : 0;
    }

    private function countKey(): string
    {
        return self::COUNT_KEY.$this->today();
    }

    private function today(): string
    {
        return Carbon::now(self::TIMEZONE)->format('Y-m-d');
    }
}
