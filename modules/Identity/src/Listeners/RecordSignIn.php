<?php

declare(strict_types=1);

namespace Modules\Identity\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Carbon;
use Modules\Core\Audit\Audit;
use Modules\Identity\Audit\IdentityAuditAction;
use Modules\Identity\Models\User;
use Modules\Identity\Support\SignInLock;

/**
 * A successful sign-in: audited, last_seen_at updated, failure count cleared.
 */
final readonly class RecordSignIn
{
    public function __construct(private Audit $audit, private SignInLock $lock) {}

    public function handle(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User) {
            return;
        }

        $user->forceFill(['last_seen_at' => Carbon::now()])->saveQuietly();
        $this->lock->clear((string) $user->email);

        $this->audit->by($user)->record(IdentityAuditAction::SIGNIN_SUCCEEDED, $user, meta: ['guard' => $event->guard]);
    }
}
