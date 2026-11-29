<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Orgs\Audit\OrgsAuditAction;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Scopes\OrgScope;
use Modules\Orgs\Support\Authorise;
use Modules\Orgs\Support\OrgAccess;
use Spatie\Permission\Models\Role;

/**
 * Gives a union account an organisation role in one organisation (ADR-028). The
 * actor needs orgs.team.manage there, and every permission of the role there too
 * (or orgs.scope.all). The role is held with that organisation as the team.
 * The actor 'system' (an approved union application, S2.11) skips those checks.
 */
final readonly class AddOrgMember
{
    public const string TEAM_MANAGE = 'orgs.team.manage';

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException when the role or person cannot be used here
     */
    public function handle(User|string $actor, Organisation $org, User $person, Role $role, ?string $title = null): OrgUser
    {
        if (is_string($actor) && $actor !== Authorise::SYSTEM) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if ($actor instanceof User && ! OrgAccess::allows($actor, self::TEAM_MANAGE, $org)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (RoleContext::of($role) !== RoleContext::Organisation) {
            throw ValidationException::withMessages(['role' => __('orgs.errors.not_organisation_role')]);
        }
        if ($person->type !== UserType::Union) {
            throw ValidationException::withMessages(['user' => __('orgs.errors.not_union_user')]);
        }

        $everything = ! $actor instanceof User || PlatformPermission::check($actor, OrgAccess::SCOPE_ALL);
        foreach ($everything ? [] : $role->permissions()->pluck('name') as $permission) {
            if ($actor instanceof User && ! OrgAccess::allows($actor, (string) $permission, $org)) {
                throw new AuthorizationException(__('orgs.errors.cannot_grant'));
            }
        }

        return $this->db->transaction(function () use ($actor, $org, $person, $role, $title): OrgUser {
            $membership = OrgUser::query()->withoutGlobalScope(OrgScope::class)
                ->firstOrNew(['organisation_id' => $org->id, 'user_id' => $person->id]);
            $membership->forceFill(['title' => $title])->save();

            PlatformPermission::asTeam($person, $org->id, fn () => $person->assignRole($role));

            $this->audit->by($actor)->record(OrgsAuditAction::ORG_USER_ADDED, $org, after: [
                'title' => $title,
            ], meta: [
                'role' => $role->name,
                'user' => $person->ulid,
            ]);

            return $membership;
        });
    }
}
