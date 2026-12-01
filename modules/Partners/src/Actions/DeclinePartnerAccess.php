<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Permissions\PlatformPermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\AccessRequestStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerAccessRequest;
use Modules\Partners\Notifications\PartnerAccessDeclined;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;

/**
 * An owner says no to someone who asked to join (S4.07). The person is emailed
 * at the address they gave, with the owner's note; the note is never written
 * to the audit log.
 */
final readonly class DeclinePartnerAccess
{
    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws LogicException when the request is not pending
     */
    public function handle(User $actor, PartnerAccessRequest $request, ?string $note): PartnerAccessRequest
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);

        $declined = $this->db->transaction(function () use ($actor, $request, $note): PartnerAccessRequest {
            $locked = PartnerAccessRequest::query()->withoutGlobalScope(PartnerScope::class)
                ->whereKey($request->id)->lockForUpdate()->firstOrFail();
            /** @var Partner $partner */
            $partner = $locked->partner()->firstOrFail();

            if (! PlatformPermission::check($actor, PartnerPolicy::MANAGE)
                && ! PartnerAccess::allows($actor, AddPartnerUser::TEAM_MANAGE, $partner)) {
                throw new AuthorizationException(__('core.errors.not_allowed'));
            }
            if ($locked->status !== AccessRequestStatus::Pending) {
                throw new LogicException('Only a pending request can be declined.');
            }

            $locked->forceFill([
                'status' => AccessRequestStatus::Declined,
                'decided_by_user_id' => $actor->id,
                'decided_at' => Carbon::now(),
                'note' => $note,
            ])->save();

            $this->audit->by($actor)->record(PartnersAuditAction::ACCESS_REQUEST_DECLINED, $partner, after: [
                'status' => AccessRequestStatus::Declined->value,
            ]);

            return $locked;
        });

        /** @var Partner $partner */
        $partner = $declined->partner()->firstOrFail();
        Notification::route('mail', $declined->email)->notify(new PartnerAccessDeclined($partner->trading_name, $note));
        $request->setRawAttributes($declined->getAttributes(), true);

        return $declined;
    }
}
