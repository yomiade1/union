<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\ChangeRequestStatus;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Models\Partner;
use Modules\Partners\Policies\PartnerLocationPolicy;
use Modules\Partners\Support\PartnerAccess;

/**
 * The partner takes back a pending change request (S5.07): business fields
 * need partners.business.manage, a location partners.locations.manage. A
 * withdrawn location in a new state is closed. Audit
 * partners.change_request.withdrawn.
 */
final readonly class WithdrawChangeRequest
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, ChangeRequest $request): void
    {
        $partner = $request->partner ?? throw new LogicException('The request has no partner.');
        $permission = $request->isLocation() ? PartnerLocationPolicy::MANAGE : SaveBusinessField::PERMISSION;
        if (! PartnerAccess::allows($actor, $permission, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->db->transaction(function () use ($actor, $request, $partner): void {
            $locked = ChangeRequest::query()->withoutGlobalScopes()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ChangeRequestStatus::Pending) {
                throw new LogicException('Only a pending change request can be withdrawn.');
            }
            $locked->forceFill(['status' => ChangeRequestStatus::Withdrawn, 'decided_at' => now()])->save();
            $location = $locked->location();
            if ($location !== null && $location->status === LocationStatus::Pending) {
                $location->forceFill(['status' => LocationStatus::Closed])->save();
            }

            $this->audit->by($actor)->record(PartnersAuditAction::CHANGE_REQUEST_WITHDRAWN, $locked, meta: [
                'partner' => $partner->ulid,
                'fields' => array_keys($locked->fields),
            ]);
        });
        $request->refresh();
    }

    /**
     * The partner's own pending request on its business fields.
     */
    public static function pendingOf(Partner $partner): ?ChangeRequest
    {
        return ChangeRequest::pendingFor($partner);
    }
}
