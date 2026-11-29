<?php

declare(strict_types=1);

namespace Modules\Messaging\Health;

use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;
use Modules\Core\Health\HealthStatus;
use Modules\Messaging\Sms\SmsManager;
use Modules\Messaging\Sms\SmsNotConfigured;
use Modules\Messaging\Sms\SmsSender;
use Throwable;

/**
 * Text messages on System → Health (PLT-04). Failed when no usable driver is set
 * up or the provider refuses it (the provider's answer is kept for 10 minutes);
 * a warning while the test message from setup was skipped or today's cap is reached.
 */
final readonly class SmsCheck implements HealthCheck
{
    public const string CACHE_KEY = 'messaging:sms:health';

    public const int CACHE_SECONDS = 600;

    public function __construct(
        private SmsManager $manager,
        private SmsSender $sender,
        private Cache $cache,
    ) {}

    public function name(): string
    {
        return 'sms';
    }

    public function run(): HealthResult
    {
        try {
            $driver = $this->manager->driver();
        } catch (SmsNotConfigured) {
            return HealthResult::failed('messaging.health.sms.not_configured');
        }

        if ($driver->name() === 'termii' && (! $this->filled('messaging.sms.termii.api_key') || ! $this->filled('messaging.sms.sender_id'))) {
            return HealthResult::failed('messaging.health.sms.not_configured');
        }

        $health = $this->providerHealth($driver->name(), fn (): HealthResult => $driver->health());
        if ($health->status === HealthStatus::Failed) {
            return $health;
        }

        $cap = setting('messaging.sms.daily_cap');
        if (! $this->sender->available()) {
            return HealthResult::warning('messaging.health.sms.cap_reached', ['cap' => is_int($cap) ? $cap : 0]);
        }

        if (setting('messaging.sms.test_skipped') === true) {
            return HealthResult::warning('messaging.health.sms.unconfirmed');
        }

        return $health;
    }

    /** Forgets the kept provider answer, after the SMS settings change. */
    public function forget(): void
    {
        try {
            $this->cache->forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Nothing kept when the cache is down.
        }
    }

    /**
     * @param  callable(): HealthResult  $check
     */
    private function providerHealth(string $driver, callable $check): HealthResult
    {
        $stored = $this->cache->get(self::CACHE_KEY);
        if (is_array($stored) && ($stored['driver'] ?? null) === $driver && is_array($stored['result'] ?? null)) {
            /** @var array{status: string, message: string, metrics: array<string, scalar|null>} $data */
            $data = $stored['result'];

            return HealthResult::fromArray($data);
        }

        $result = $check();
        $this->cache->put(self::CACHE_KEY, ['driver' => $driver, 'result' => $result->toArray()], self::CACHE_SECONDS);

        return $result;
    }

    private function filled(string $key): bool
    {
        $value = setting($key);

        return is_string($value) && $value !== '';
    }
}
