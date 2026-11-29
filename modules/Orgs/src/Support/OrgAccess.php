<?php

declare(strict_types=1);

namespace Modules\Orgs\Support;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Scopes\OrgScope;

/**
 * "May this person do X here?" (ADR-028): a permission on an organisation role
 * held at the organisation or any level above it, or a platform permission plus
 * orgs.scope.all. A suspended organisation (or one under a suspended one) allows
 * nothing to organisation roles.
 */
final class OrgAccess
{
    public const string SCOPE_ALL = 'orgs.scope.all';

    public const string PORTAL_ACCESS = 'orgs.portal.access';

    public static function allows(User $user, string $permission, Organisation $org): bool
    {
        if (PlatformPermission::check($user, $permission) && PlatformPermission::check($user, self::SCOPE_ALL)) {
            return true;
        }

        return self::heldAt($user, $permission, [...$org->ancestorIds(), $org->id]) && $org->isUsable();
    }

    /**
     * The person's usable organisations (an org_user row), in tree order.
     *
     * @return Collection<int, Organisation>
     */
    public static function organisationsFor(User $user): Collection
    {
        $organisations = Organisation::query()->withoutGlobalScope(OrgScope::class)
            ->whereIn('id', OrgUser::query()->withoutGlobalScope(OrgScope::class)->select('organisation_id')->where('user_id', $user->id))
            ->orderBy('path')
            ->get();

        $ancestors = $organisations->flatMap(fn (Organisation $org): array => $org->ancestorIds())->unique()->values()->all();
        $suspended = $ancestors === [] ? [] : Organisation::query()->withoutGlobalScope(OrgScope::class)
            ->whereKey($ancestors)->where('status', OrganisationStatus::Suspended)->pluck('id')->all();

        return $organisations->filter(fn (Organisation $org): bool => $org->status !== OrganisationStatus::Suspended
            && array_intersect($org->ancestorIds(), $suspended) === [])->values();
    }

    /**
     * May the person use the union portal for this organisation now?
     */
    public static function canEnter(User $user, Organisation $org): bool
    {
        $member = OrgUser::query()->withoutGlobalScope(OrgScope::class)
            ->where('organisation_id', $org->id)->where('user_id', $user->id)->exists();

        return $member && self::allows($user, self::PORTAL_ACCESS, $org);
    }

    /**
     * One query: the permission on an organisation role the user holds at one of
     * $organisationIds, or given to the user directly at one of them.
     *
     * @param  list<int>  $organisationIds
     */
    private static function heldAt(User $user, string $permission, array $organisationIds): bool
    {
        $viaRole = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->select('permissions.id')
            ->where('model_has_roles.model_type', $user->getMorphClass())
            ->where('model_has_roles.model_id', $user->id)
            ->whereIn('model_has_roles.organisation_id', $organisationIds)
            ->where('roles.context', RoleContext::Organisation->value)
            ->where('permissions.name', $permission)
            ->where('permissions.guard_name', Roles::GUARD);

        $direct = DB::table('model_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->select('permissions.id')
            ->where('model_has_permissions.model_type', $user->getMorphClass())
            ->where('model_has_permissions.model_id', $user->id)
            ->whereIn('model_has_permissions.organisation_id', $organisationIds)
            ->where('permissions.name', $permission)
            ->where('permissions.guard_name', Roles::GUARD);

        return $viaRole->unionAll($direct)->exists();
    }
}
