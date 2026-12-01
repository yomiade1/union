<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Support\Security\Hasher;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Modules\Core\Audit\Audit;
use Modules\Identity\Audit\IdentityAuditAction;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Models\User;

/**
 * Checks a code sent by SendEmailCode (S4.06). A wrong code adds an attempt;
 * after identity.code_max_attempts the code is spent. The right code sets
 * email_verified_at, forgets the code and is audited (without the code).
 */
final readonly class CheckEmailCode
{
    public function __construct(private Cache $cache, private Audit $audit) {}

    /**
     * @throws CodeCheckFailed
     */
    public function handle(User $user, string $code): void
    {
        $key = SendEmailCode::KEY.$user->ulid;
        $max = setting('identity.code_max_attempts');
        $max = is_int($max) ? $max : 0;

        $stored = $this->cache->get($key);
        if (! is_array($stored) || ! is_string($stored['hash'] ?? null) || ! is_int($stored['attempts'] ?? null) || ! is_int($stored['expires_at'] ?? null)) {
            throw new CodeCheckFailed(CodeFailure::NoCode);
        }
        if ($stored['expires_at'] <= Carbon::now()->getTimestamp()) {
            throw new CodeCheckFailed(CodeFailure::Expired);
        }
        if ($stored['attempts'] >= $max) {
            throw new CodeCheckFailed(CodeFailure::TooManyAttempts, 0);
        }

        if (! hash_equals($stored['hash'], Hasher::hash($code, SendEmailCode::HASH_PURPOSE.$user->ulid))) {
            $stored['attempts']++;
            $this->cache->put($key, $stored, Carbon::createFromTimestamp($stored['expires_at']));
            $left = max(0, $max - $stored['attempts']);

            throw new CodeCheckFailed($left > 0 ? CodeFailure::Wrong : CodeFailure::TooManyAttempts, $left);
        }

        $user->forceFill(['email_verified_at' => Carbon::now()])->save();
        $this->cache->forget($key);
        $this->audit->by($user)->record(IdentityAuditAction::EMAIL_CONFIRMED, $user);
    }
}
