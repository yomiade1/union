<?php

declare(strict_types=1);

namespace Modules\Members\Listeners;

use Illuminate\Auth\Events\Login;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Members\Actions\ClaimFamilyInvite;

/**
 * A member-type sign-in (code or trusted device) claims a family invite for that
 * phone (S3.18). Not queued: the first page after sign-in already shows the result.
 */
final readonly class ClaimFamilyInviteOnSignIn
{
    public function __construct(private ClaimFamilyInvite $claim) {}

    public function handle(Login $event): void
    {
        if ($event->user instanceof User && $event->user->type === UserType::Member) {
            $this->claim->handle($event->user);
        }
    }
}
