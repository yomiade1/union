<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Orgs\Audit\OrgsAuditAction;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Support\OrgAccess;

/**
 * Takes a person out of an organisation: their roles and direct permissions held
 * there, then the org_user row. Their portal access ends on the next request
 * (OrgAccess::canEnter).
 */
final readonly class RemoveOrgMember
{
    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException without orgs.team.manage at the organisation
     */
    public function handle(User $actor, OrgUser $membership): void
    {
        $org = $membership->organisation;
        if (! OrgAccess::allows($actor, AddOrgMember::TEAM_MANAGE, $org)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $person = $membership->user;
        $team = 'organisation_id';

        $this->db->transaction(function () use ($actor, $membership, $org, $person, $team): void {
            $roles = $this->db->table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', $person->getMorphClass())
                ->where('model_has_roles.model_id', $person->id)
                ->where('model_has_roles.'.$team, $org->id)
                ->orderBy('roles.name')
                ->pluck('roles.name')->all();

            foreach (['model_has_roles', 'model_has_permissions'] as $table) {
                $this->db->table($table)
                    ->where('model_type', $person->getMorphClass())
                    ->where('model_id', $person->id)
                    ->where($team, $org->id)
                    ->delete();
            }
            $membership->delete();

            $this->audit->by($actor)->record(OrgsAuditAction::ORG_USER_REMOVED, $org, before: [
                'roles' => $roles,
            ], meta: [
                'user' => $person->ulid,
            ]);
        });

        $person->unsetRelation('roles')->unsetRelation('permissions');
    }
}
