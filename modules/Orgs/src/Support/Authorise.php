<?php

declare(strict_types=1);

namespace Modules\Orgs\Support;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Modules\Identity\Models\User;
use Modules\Orgs\Models\Organisation;

/**
 * Who may change the organisation tree: the system, or users with the platform
 * permission orgs.organisations.manage. Changing an organisation, or adding one
 * under a parent, also needs that permission there (OrgAccess::allows, so
 * platform staff need orgs.scope.all as well).
 */
final class Authorise
{
    public const string SYSTEM = 'system';

    public const string MANAGE = 'orgs.organisations.manage';

    /**
     * @param  Organisation|null  $within  the organisation changed, or the parent of a new one
     *
     * @throws AuthorizationException
     */
    public static function manage(User|string $actor, ?Organisation $within = null): void
    {
        $allowed = $actor instanceof User
            ? PlatformPermission::check($actor, self::MANAGE) && ($within === null || OrgAccess::allows($actor, self::MANAGE, $within))
            : $actor === self::SYSTEM;

        if (! $allowed) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
    }
}
