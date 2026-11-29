<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use App\Support\Security\Hasher;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Locks an account after repeated failed sign-ins (docs/SECURITY.md §1).
 * Keys hold a lookup hash of the email address, never the address itself.
 */
final readonly class SignInLock
{
    public function __construct(private Cache $cache) {}

    public function isLocked(string $email): bool
    {
        return $email !== '' && $this->cache->has($this->key('lock', $email));
    }

    /**
     * Counts a failure. Returns true when this failure locks the account.
     */
    public function recordFailure(string $email): bool
    {
        if ($email === '' || $this->isLocked($email)) {
            return false;
        }

        $seconds = $this->minutes() * 60;
        $failures = $this->key('failures', $email);
        $this->cache->add($failures, 0, $seconds);
        $count = (int) $this->cache->increment($failures);

        if ($count < $this->maxFailures()) {
            return false;
        }

        $this->cache->put($this->key('lock', $email), true, $seconds);
        $this->cache->forget($failures);

        return true;
    }

    public function clear(string $email): void
    {
        $this->cache->forget($this->key('failures', $email));
        $this->cache->forget($this->key('lock', $email));
    }

    public function minutes(): int
    {
        return (int) setting('identity.signin.lock_minutes');
    }

    private function maxFailures(): int
    {
        return (int) setting('identity.signin.max_failures');
    }

    private function key(string $kind, string $email): string
    {
        return "identity:signin:{$kind}:".Hasher::hash($email, 'login');
    }
}
