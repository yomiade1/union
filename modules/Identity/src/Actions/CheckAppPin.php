<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Carbon;
use Modules\Identity\Exceptions\AppPinLocked;
use Modules\Identity\Models\User;

/**
 * Checks a member's app PIN (MEM-11). Wrong tries are counted in the cache;
 * at identity.app_pin.max_attempts the PIN is locked for
 * identity.app_pin.lock_minutes. A right PIN clears the count. The PIN is
 * never logged.
 */
final readonly class CheckAppPin
{
    public function __construct(private Cache $cache, private Hasher $hasher) {}

    /**
     * @throws AppPinLocked while the PIN is locked, and on the wrong try that locks it
     */
    public function handle(User $member, string $pin): bool
    {
        $this->assertNotLocked($member);

        $hash = $member->getAttribute('app_pin_hash');
        if (is_string($hash) && $pin !== '' && $this->hasher->check($pin, $hash)) {
            $this->cache->forget($this->key($member));

            return true;
        }

        $seconds = self::lockMinutes() * 60;
        $this->cache->add($this->key($member), 0, $seconds);
        $count = (int) $this->cache->increment($this->key($member));

        if ($count >= self::maxAttempts()) {
            $this->cache->put($this->key($member).':locked', Carbon::now()->addSeconds($seconds)->getTimestamp(), $seconds);
            $this->cache->forget($this->key($member));

            throw new AppPinLocked($seconds);
        }

        return false;
    }

    /** Wrong tries left before the PIN locks. */
    public function attemptsLeft(User $member): int
    {
        return max(0, self::maxAttempts() - (int) $this->cache->get($this->key($member), 0));
    }

    /** Seconds until the PIN can be tried again, or null when it is not locked. */
    public function lockedFor(User $member): ?int
    {
        // Redis gives numbers back as strings.
        $until = $this->cache->get($this->key($member).':locked');
        if (! is_numeric($until)) {
            return null;
        }

        $left = (int) $until - Carbon::now()->getTimestamp();

        return $left > 0 ? $left : null;
    }

    /** Clears the count and the lock, when the PIN is removed. */
    public function clear(User $member): void
    {
        $this->cache->forget($this->key($member));
        $this->cache->forget($this->key($member).':locked');
    }

    private function assertNotLocked(User $member): void
    {
        $left = $this->lockedFor($member);
        if ($left !== null) {
            throw new AppPinLocked($left);
        }
    }

    private function key(User $member): string
    {
        return "identity:pin:{$member->ulid}";
    }

    private static function maxAttempts(): int
    {
        return (int) setting('identity.app_pin.max_attempts');
    }

    private static function lockMinutes(): int
    {
        return (int) setting('identity.app_pin.lock_minutes');
    }
}
