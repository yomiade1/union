<?php

declare(strict_types=1);

namespace App\Support\Permissions;

use Closure;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission checks with no organisation (team null), so a role held in an
 * organisation never counts on the platform (ADR-028). Spatie caches a model's
 * roles and permissions for the team they were loaded with: every switch unsets
 * them and puts the earlier ones back afterwards.
 */
final class PlatformPermission
{
    public static function check(User $user, string $permission): bool
    {
        return self::asTeam($user, null, fn (): bool => $user->checkPermissionTo($permission, Roles::GUARD));
    }

    /**
     * Runs $fn with the permission team set to $teamId, then restores the team
     * and the user's cached roles and permissions.
     *
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public static function asTeam(User $user, ?int $teamId, Closure $fn): mixed
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $loaded = array_intersect_key($user->getRelations(), ['roles' => true, 'permissions' => true]);

        $registrar->setPermissionsTeamId($teamId);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $fn();
        } finally {
            $registrar->setPermissionsTeamId($previous);
            $user->unsetRelation('roles')->unsetRelation('permissions');
            foreach ($loaded as $relation => $value) {
                $user->setRelation($relation, $value);
            }
        }
    }
}
