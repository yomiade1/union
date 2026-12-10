<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\LocationAccess;
use Modules\Partners\Support\OwnerNotice;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;
use Spatie\Permission\Models\Role;

/**
 * Changes a person's role or shops on the Team page (S5.08, PTR-08):
 * partners.team.manage at the partner; the new role must be a partner role
 * whose every permission the actor holds; nobody changes their own role; the
 * last active Partner owner keeps the role. Becoming an owner emails the other
 * owners and the contact email. Audit partners.team.changed (meta user, role,
 * count of shops, 0 for all).
 */
final readonly class ChangePartnerUser
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private SetPartnerUserLocations $locations,
    ) {}

    /**
     * @param  list<int>  $locationIds
     *
     * @throws AuthorizationException
     * @throws ValidationException role or locations
     */
    public function handle(User $actor, PartnerUser $row, ?Role $role, ?bool $allLocations, array $locationIds = []): void
    {
        $partner = $row->partner ?? throw new LogicException('The row has no partner.');
        $person = $row->user ?? throw new LogicException('The row has no person.');
        if (! PartnerAccess::allows($actor, AddPartnerUser::TEAM_MANAGE, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if ($row->status !== PartnerUserStatus::Active) {
            throw new LogicException('Only an active person can be changed.');
        }

        $newRole = $role !== null && $role->id !== $row->role_id ? $role : null;
        if ($newRole !== null) {
            self::checkRole($actor, $partner, $row, $newRole);
        }

        $becameOwner = $this->db->transaction(function () use ($actor, $partner, $person, $row, $newRole, $allLocations, $locationIds): bool {
            $locked = PartnerUser::query()->withoutGlobalScope(PartnerScope::class)->whereKey($row->id)->lockForUpdate()->firstOrFail();
            $owner = PartnerRoles::find(PartnerRoles::OWNER);
            if ($newRole !== null && $locked->role_id === $owner->id && self::ownersLeft($partner, $owner) <= 1) {
                throw ValidationException::withMessages(['role' => __('partners.team.errors.last_owner')]);
            }
            if ($newRole !== null) {
                $locked->forceFill(['role_id' => $newRole->id])->save();
            }
            if ($allLocations !== null) {
                $this->locations->handle($locked, $allLocations, $locationIds);
            }

            $this->audit->by($actor)->record(PartnersAuditAction::TEAM_CHANGED, $partner, meta: [
                'partner' => $partner->ulid,
                'user' => $person->ulid,
                'role' => ($newRole ?? $locked->role)?->name,
                'count' => count(SetPartnerUserLocations::chosen($locked)),
            ]);

            return $newRole !== null && $newRole->id === $owner->id;
        });

        PartnerAccess::forget($person);
        LocationAccess::forget($person);
        $row->refresh();
        if ($becameOwner) {
            OwnerNotice::send($partner, $person, $actor);
        }
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public static function checkRole(User $actor, Partner $partner, PartnerUser $row, Role $role): void
    {
        if (RoleContext::of($role) !== RoleContext::Partner) {
            throw new InvalidArgumentException('Only a role with context partner can be held at a partner.');
        }
        if ($row->user_id === $actor->id) {
            throw ValidationException::withMessages(['role' => __('partners.team.errors.own_role')]);
        }
        foreach ($role->permissions()->pluck('name') as $permission) {
            if (! PartnerAccess::allows($actor, (string) $permission, $partner)) {
                throw ValidationException::withMessages(['role' => __('partners.team.errors.role_above')]);
            }
        }
    }

    /**
     * Active rows of the partner holding the owner role.
     */
    public static function ownersLeft(Partner $partner, Role $owner): int
    {
        return PartnerUser::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->where('status', PartnerUserStatus::Active->value)->where('role_id', $owner->id)->count();
    }
}
