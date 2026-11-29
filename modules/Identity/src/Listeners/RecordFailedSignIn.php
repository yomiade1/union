<?php

declare(strict_types=1);

namespace Modules\Identity\Listeners;

use App\Support\Security\Mask;
use Illuminate\Auth\Events\Failed;
use Modules\Core\Audit\Audit;
use Modules\Identity\Audit\IdentityAuditAction;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\SignInLocked;
use Modules\Identity\Support\SignInLock;

/**
 * A failed sign-in: audited with the email masked, counted towards the account
 * lock. When the lock starts, that is audited too and the user is emailed.
 */
final readonly class RecordFailedSignIn
{
    public function __construct(private Audit $audit, private SignInLock $lock) {}

    public function handle(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;
        $email = is_string($email) ? mb_strtolower(trim($email)) : '';
        $user = $event->user instanceof User ? $event->user : null;
        $meta = ['email' => $email === '' ? null : Mask::email($email), 'guard' => $event->guard];

        $this->audit->by('guest')->record(IdentityAuditAction::SIGNIN_FAILED, $user, meta: $meta);

        if (! $this->lock->recordFailure($email)) {
            return;
        }

        $minutes = $this->lock->minutes();
        $this->audit->by('system')->record(IdentityAuditAction::SIGNIN_LOCKED, $user, meta: $meta + ['minutes' => $minutes]);

        $user?->notify(new SignInLocked($minutes));
    }
}
