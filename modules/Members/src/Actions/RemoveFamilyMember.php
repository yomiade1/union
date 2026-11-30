<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\DependantRemoval;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Members\Notifications\FamilyRemovedNotice;
use Modules\Members\Support\MemberAccess;

/**
 * Ends a family member's access (MEM-05, THREAT-MODEL T26). Removed by the member
 * or because the member stopped being confirmed: every device of the family user
 * is signed out, so TrackMemberDevice ends their session on the next request
 * (ADR-026). Removed because they joined on their own: their session stays.
 * Audited with the reason only; the member's own removal texts the family user.
 */
final readonly class RemoveFamilyMember
{
    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * A family member who sends their own proof stops being a family member (`joined`), in the caller's transaction.
     */
    public function joined(User $user): void
    {
        Dependant::query()->where('user_id', $user->id)->live()->with('member')->get()
            ->each(function (Dependant $dependant): void {
                if ($dependant->member !== null) {
                    $this->handle($dependant->member, $dependant, DependantRemoval::Joined);
                }
            });
    }

    public function handle(Member $member, Dependant $dependant, DependantRemoval $reason): void
    {
        if ($dependant->member_id !== $member->id) {
            throw new LogicException('A member removes only their own family members.');
        }

        $this->db->transaction(function () use ($member, $dependant, $reason): void {
            $locked = Dependant::query()->lockForUpdate()->findOrFail($dependant->id);
            if (! $locked->isLive()) {
                $dependant->setRawAttributes($locked->getAttributes(), true);

                return;
            }

            $now = CarbonImmutable::now();
            $locked->forceFill([
                'status' => DependantStatus::Removed,
                'removed_at' => $now,
                'removed_reason' => $reason,
            ])->save();
            $dependant->setRawAttributes($locked->getAttributes(), true);

            if ($locked->user_id !== null && $reason !== DependantRemoval::Joined) {
                Device::query()->where('user_id', $locked->user_id)->whereNull('signed_out_at')
                    ->update(['signed_out_at' => $now, 'token_hash' => null, 'updated_at' => $now]);
            }

            $actor = $reason === DependantRemoval::ByMember ? $member->user()->first() : null;
            $this->audit->by($actor ?? 'system')->record(MembersAuditAction::DEPENDANT_REMOVED, $locked, meta: ['reason' => $reason->value]);

            $userId = $locked->user_id;
            $memberId = $member->id;
            DB::afterCommit(function () use ($userId, $memberId, $reason): void {
                if ($userId === null) {
                    return;
                }
                $user = User::query()->find($userId);
                if ($user === null) {
                    return;
                }
                MemberAccess::forget($user);
                if ($reason === DependantRemoval::ByMember) {
                    $user->notify(new FamilyRemovedNotice($memberId));
                }
            });
        });
    }
}
