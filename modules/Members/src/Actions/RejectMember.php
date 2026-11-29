<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Events\MemberRejected;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Notifications\MemberRejectedNotice;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Turns down an open verification (MEM-03, UNI-02): member status rejected, the
 * verification rejected with the reason, audited, then MemberRejected and a
 * text after commit. Same authorisation as ApproveMember.
 */
final readonly class RejectMember
{
    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User|string $actor, MemberVerification $verification, RejectReason $reason, ?string $note = null): Member
    {
        ApproveMember::authorise($actor, $verification);

        return $this->db->transaction(function () use ($actor, $verification, $reason, $note): Member {
            $locked = ApproveMember::lockOpen($verification);
            $member = Member::query()->withoutGlobalScope(OrgScope::class)->lockForUpdate()->findOrFail($locked->member_id);
            $now = CarbonImmutable::now();

            $member->forceFill(['status' => MemberStatus::Rejected])->save();
            $locked->forceFill([
                'result' => VerificationResult::Rejected,
                'reason' => $reason->value,
                'reviewer_id' => $actor instanceof User ? $actor->id : null,
                'decided_at' => $now,
                'note' => ApproveMember::note($note),
            ])->save();
            $verification->setRawAttributes($locked->getAttributes(), true);
            ApproveMember::expireEvidence($locked, $now);

            $this->audit->by($actor)->record(MembersAuditAction::MEMBER_REJECTED, $member, meta: ['reason' => $reason->value]);

            $memberId = $member->id;
            $organisationId = $member->organisation_id;
            DB::afterCommit(function () use ($memberId, $organisationId): void {
                MemberRejected::dispatch($memberId);
                ApproveMember::forgetCounts($organisationId);
                Member::query()->withoutGlobalScope(OrgScope::class)->with('user')->find($memberId)?->user?->notify(new MemberRejectedNotice($memberId));
            });

            return $member;
        });
    }
}
