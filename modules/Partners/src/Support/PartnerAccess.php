<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use ArrayObject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Scopes\PartnerScope;
use Spatie\Permission\Models\Role;
use WeakReference;

/**
 * "May this person do X for this partner?" (ADR-038): an active partner account
 * with an active partner_user row whose partner role holds the permission, at a
 * partner that has not left and is not deleted. Platform staff never pass:
 * they act through admin pages and platform permissions. A person's
 * permissions at a partner are read once per request (one query); call
 * forget() after changing their row or role in the same request.
 */
final class PartnerAccess
{
    public const string PORTAL_ACCESS = 'partners.portal.access';

    /** Container key of the per-request memo (scoped in PartnersServiceProvider). */
    public const string MEMO = 'partners.access.memo';

    public static function allows(User $user, string $permission, Partner $partner): bool
    {
        if (! self::isPartnerAccount($user) || ! self::isOpen($partner)) {
            return false;
        }

        return in_array($permission, self::permissionsAt($user, $partner), true);
    }

    public static function canEnter(User $user, Partner $partner): bool
    {
        return self::allows($user, self::PORTAL_ACCESS, $partner);
    }

    /**
     * The partners the person has an active row at, leaving out partners that
     * have left or are deleted, by trading name.
     *
     * @return Collection<int, Partner>
     */
    public static function partnersFor(User $user): Collection
    {
        if (! self::isPartnerAccount($user)) {
            return new Collection;
        }

        return Partner::query()->withoutGlobalScope(PartnerScope::class)
            ->whereIn('id', PartnerUser::query()->withoutGlobalScope(PartnerScope::class)->select('partner_id')
                ->where('user_id', $user->id)->where('status', PartnerUserStatus::Active->value))
            ->where('status', '!=', PartnerStatus::Offboarded->value)
            ->orderBy('trading_name')
            ->get();
    }

    /**
     * The person's partner role at the partner (active row only).
     */
    public static function roleOf(User $user, Partner $partner): ?Role
    {
        $roleId = PartnerUser::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->where('user_id', $user->id)
            ->where('status', PartnerUserStatus::Active->value)->value('role_id');

        return $roleId === null ? null : Role::query()->where('context', RoleContext::Partner->value)->whereKey($roleId)->first();
    }

    /**
     * Forgets what this request knows about the person's partner permissions.
     */
    public static function forget(User $user): void
    {
        $memo = self::memo();
        foreach (array_keys($memo->getArrayCopy()) as $key) {
            if (str_starts_with((string) $key, $user->id.':')) {
                unset($memo[$key]);
            }
        }
    }

    /**
     * One query: the permission names of the person's partner role at the partner.
     *
     * @return list<string>
     */
    private static function permissionsAt(User $user, Partner $partner): array
    {
        $memo = self::memo();
        $key = $user->id.':'.$partner->id;
        if (! isset($memo[$key])) {
            /** @var list<string> $names */
            $names = DB::table('partner_user')
                ->join('roles', 'roles.id', '=', 'partner_user.role_id')
                ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('partner_user.partner_id', $partner->id)
                ->where('partner_user.user_id', $user->id)
                ->where('partner_user.status', PartnerUserStatus::Active->value)
                ->where('roles.context', RoleContext::Partner->value)
                ->where('permissions.guard_name', Roles::GUARD)
                ->pluck('permissions.name')
                ->map(fn (mixed $name): string => (string) $name)
                ->values()
                ->all();
            $memo[$key] = $names;
        }

        /** @var list<string> */
        return $memo[$key];
    }

    private static function isPartnerAccount(User $user): bool
    {
        return $user->type === UserType::Partner && $user->status === UserStatus::Active;
    }

    private static function isOpen(Partner $partner): bool
    {
        return $partner->status !== PartnerStatus::Offboarded && ! $partner->trashed();
    }

    /**
     * The memo for the current request. It lives in a scoped binding (reset
     * between queued jobs) and starts again when the request object changes
     * (each request in a test).
     *
     * @return ArrayObject<string, mixed>
     */
    private static function memo(): ArrayObject
    {
        /** @var ArrayObject<string, mixed> $memo */
        $memo = app(self::MEMO);
        $request = app('request');
        $owner = $memo['__request'] ?? null;
        if (! $owner instanceof WeakReference || $owner->get() !== $request) {
            $memo->exchangeArray(['__request' => WeakReference::create($request)]);
        }

        return $memo;
    }
}
