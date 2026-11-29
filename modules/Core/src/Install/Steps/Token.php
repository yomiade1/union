<?php

declare(strict_types=1);

namespace Modules\Core\Install\Steps;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as Config;
use SensitiveParameter;

/**
 * Step 1: the setup code from the server settings (INSTALL_TOKEN). Five wrong
 * codes lock the installer for an hour, whoever sends them.
 */
final readonly class Token
{
    public const string OK = 'ok';

    public const string WRONG = 'wrong';

    public const string LOCKED = 'locked';

    public const int MIN_LENGTH = 32;

    public const int MAX_FAILURES = 5;

    public const int LOCK_SECONDS = 3600;

    private const string FAILURES_KEY = 'core:install:failures';

    private const string LOCK_KEY = 'core:install:locked';

    public function __construct(private Config $config, private Repository $cache) {}

    /** INSTALL_TOKEN is set and long enough. */
    public function configured(): bool
    {
        return mb_strlen($this->token()) >= self::MIN_LENGTH;
    }

    public function locked(): bool
    {
        return $this->cache->has(self::LOCK_KEY);
    }

    /**
     * Checks a code: OK, WRONG or LOCKED. A wrong code counts towards the lock;
     * a locked installer refuses every code, the right one too.
     */
    public function check(#[SensitiveParameter] string $given): string
    {
        if (! $this->configured() || $this->locked()) {
            return self::LOCKED;
        }

        if (hash_equals($this->token(), $given)) {
            $this->cache->forget(self::FAILURES_KEY);

            return self::OK;
        }

        $this->cache->add(self::FAILURES_KEY, 0, self::LOCK_SECONDS);
        $failures = (int) $this->cache->increment(self::FAILURES_KEY);
        if ($failures < self::MAX_FAILURES) {
            return self::WRONG;
        }

        $this->cache->put(self::LOCK_KEY, true, self::LOCK_SECONDS);
        $this->cache->forget(self::FAILURES_KEY);

        return self::LOCKED;
    }

    /**
     * A keyed fingerprint of the current code, kept in the session after a right
     * code so a later change of INSTALL_TOKEN signs the installer out. The code
     * itself is never stored.
     */
    public function fingerprint(): string
    {
        return hash_hmac('sha256', 'install', $this->token());
    }

    public function matchesFingerprint(mixed $fingerprint): bool
    {
        return $this->configured() && is_string($fingerprint) && hash_equals($this->fingerprint(), $fingerprint);
    }

    private function token(): string
    {
        $token = $this->config->get('platform.install_token');

        return is_string($token) ? trim($token) : '';
    }
}
