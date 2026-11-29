<?php

declare(strict_types=1);

namespace Modules\Orgs\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Modules\Identity\Models\User;

/**
 * Who may change the organisation tree: users with orgs.organisations.manage
 * (S2.09 adds the scope check), or the system.
 */
final class Authorise
{
    public const string SYSTEM = 'system';

    /**
     * @throws AuthorizationException
     */
    public static function manage(User|string $actor): void
    {
        $allowed = $actor instanceof User ? $actor->can('orgs.organisations.manage') : $actor === self::SYSTEM;

        if (! $allowed) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
    }
}
