<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Handlers\TeamTask;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\LocationAccess;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;

/**
 * Removes a person from a partner's team (S5.08): partners.team.manage at the
 * partner; the row becomes `removed` (its shops are kept for history) and
 * PartnerAccess refuses the person from their next request; the last active
 * Partner owner cannot be removed, and nobody removes themselves here. Audit
 * partners.team.removed.
 */
final readonly class RemovePartnerUser
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private TeamTask $teamTask,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException `role` for the last owner or oneself
     */
    public function handle(User $actor, PartnerUser $row): void
    {
        $partner = $row->partner ?? throw new LogicException('The row has no partner.');
        $person = $row->user ?? throw new LogicException('The row has no person.');
        if (! PartnerAccess::allows($actor, AddPartnerUser::TEAM_MANAGE, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if ($row->user_id === $actor->id) {
            throw ValidationException::withMessages(['role' => __('partners.team.errors.remove_self')]);
        }

        $this->db->transaction(function () use ($actor, $partner, $person, $row): void {
            $locked = PartnerUser::query()->withoutGlobalScope(PartnerScope::class)->whereKey($row->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PartnerUserStatus::Active) {
                throw new LogicException('Only an active person can be removed.');
            }
            $owner = PartnerRoles::find(PartnerRoles::OWNER);
            if ($locked->role_id === $owner->id && ChangePartnerUser::ownersLeft($partner, $owner) <= 1) {
                throw ValidationException::withMessages(['role' => __('partners.team.errors.last_owner')]);
            }
            $locked->forceFill(['status' => PartnerUserStatus::Removed])->save();

            $this->audit->by($actor)->record(PartnersAuditAction::TEAM_REMOVED, $partner, meta: [
                'partner' => $partner->ulid,
                'user' => $person->ulid,
            ]);
        });

        PartnerAccess::forget($person);
        LocationAccess::forget($person);
        $row->refresh();
        $this->teamTask->refreshPartner($partner);
    }
}
