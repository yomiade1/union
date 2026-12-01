<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;
use Spatie\Permission\Models\Role;

/**
 * Gives a partner account one partner role at a partner (ADR-038). The actor is
 * 'system' (apply, S4.05), staff with partners.partners.manage, or a person of
 * the partner with partners.team.manage there who also holds every permission
 * of the role. A removed row is made active again with the new role. Nothing
 * is written to model_has_roles.
 */
final readonly class AddPartnerUser
{
    public const string SYSTEM = 'system';

    public const string TEAM_MANAGE = 'partners.team.manage';

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException when the role is not a partner role
     * @throws ValidationException when the person is not a partner account
     */
    public function handle(User|string $actor, Partner $partner, User $person, Role $role): PartnerUser
    {
        $this->authorise($actor, $partner, $role);

        if (RoleContext::of($role) !== RoleContext::Partner) {
            throw new InvalidArgumentException('Only a role with context partner can be held at a partner.');
        }
        if ($person->type !== UserType::Partner) {
            throw ValidationException::withMessages(['email' => __('partners.errors.other_account_type')]);
        }

        $row = $this->db->transaction(function () use ($actor, $partner, $person, $role): PartnerUser {
            $row = PartnerUser::query()->withoutGlobalScope(PartnerScope::class)
                ->where('partner_id', $partner->id)->where('user_id', $person->id)->lockForUpdate()->first()
                ?? (new PartnerUser)->forceFill(['partner_id' => $partner->id, 'user_id' => $person->id]);

            $row->forceFill([
                'role_id' => $role->id,
                'status' => PartnerUserStatus::Active,
                'invited_by_user_id' => $actor instanceof User ? $actor->id : $row->invited_by_user_id,
            ])->save();

            $this->audit->by($actor)->record(PartnersAuditAction::PARTNER_USER_ADDED, $partner, meta: [
                'role' => $role->name,
                'user' => $person->ulid,
            ]);

            return $row;
        });

        PartnerAccess::forget($person);

        return $row;
    }

    /**
     * @throws AuthorizationException
     */
    private function authorise(User|string $actor, Partner $partner, Role $role): void
    {
        if (is_string($actor)) {
            if ($actor !== self::SYSTEM) {
                throw new AuthorizationException(__('core.errors.not_allowed'));
            }

            return;
        }
        if (PlatformPermission::check($actor, PartnerPolicy::MANAGE)) {
            return;
        }
        if (! PartnerAccess::allows($actor, self::TEAM_MANAGE, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        foreach ($role->permissions()->pluck('name') as $permission) {
            if (! PartnerAccess::allows($actor, (string) $permission, $partner)) {
                throw new AuthorizationException(__('core.errors.not_allowed'));
            }
        }
    }
}
