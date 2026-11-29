<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Carbon;
use Modules\Identity\Exceptions\ReauthenticationRequired;
use Modules\Identity\Models\User;
use SensitiveParameter;

/**
 * Recent re-authentication for sensitive actions (docs/SECURITY.md §2): the user
 * entered their password within identity.reauth.minutes. Uses the framework's
 * session key, so the `password.confirm` middleware agrees with it.
 */
final readonly class Reauthentication
{
    public const string SESSION_KEY = 'auth.password_confirmed_at';

    public function __construct(private Session $session, private Hasher $hasher) {}

    public function confirm(User $user, #[SensitiveParameter] string $password): bool
    {
        if ($user->password === null || ! $this->hasher->check($password, $user->password)) {
            return false;
        }

        $this->session->put(self::SESSION_KEY, Carbon::now()->unix());

        return true;
    }

    public function isRecent(): bool
    {
        $confirmedAt = $this->session->get(self::SESSION_KEY);

        return is_numeric($confirmedAt)
            && Carbon::now()->unix() - (int) $confirmedAt <= (int) setting('identity.reauth.minutes') * 60;
    }

    /**
     * @throws ReauthenticationRequired
     */
    public function ensureRecent(): void
    {
        if (! $this->isRecent()) {
            throw new ReauthenticationRequired;
        }
    }
}
