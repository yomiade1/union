<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\AccessRequestStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerAccessRequest;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerRoles;
use Spatie\Permission\Models\Role;

/**
 * An owner adds the person who asked to join (S4.07): only a pending request
 * that has not expired, and never as Partner owner. InvitePartnerUser makes or
 * finds the account, checks the owner's rights and sends the email.
 */
final readonly class ApprovePartnerAccess
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private InvitePartnerUser $invite,
    ) {}

    /**
     * @throws LogicException when the request is not pending or has expired
     * @throws InvalidArgumentException when the role is Partner owner
     * @throws AuthorizationException
     * @throws ValidationException when the email belongs to another kind of account
     */
    public function handle(User $actor, PartnerAccessRequest $request, Role $role): PartnerAccessRequest
    {
        if ($role->name === PartnerRoles::OWNER) {
            throw new InvalidArgumentException('A request to join cannot be approved as Partner owner.');
        }

        return $this->db->transaction(function () use ($actor, $request, $role): PartnerAccessRequest {
            $locked = PartnerAccessRequest::query()->withoutGlobalScope(PartnerScope::class)
                ->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw new LogicException('Only a pending request that has not expired can be approved.');
            }

            /** @var Partner $partner */
            $partner = $locked->partner()->firstOrFail();
            $user = $this->invite->handle($actor, $partner, $locked->name, $locked->email, $role);

            $locked->forceFill([
                'status' => AccessRequestStatus::Approved,
                'decided_by_user_id' => $actor->id,
                'decided_at' => Carbon::now(),
                'role_id' => $role->id,
            ])->save();

            $this->audit->by($actor)->record(PartnersAuditAction::ACCESS_REQUEST_APPROVED, $partner, after: [
                'status' => AccessRequestStatus::Approved->value,
            ], meta: [
                'role' => $role->name,
                'user' => $user->ulid,
            ]);

            $request->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
