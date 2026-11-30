<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Events\MemberLapsed;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Notifications\MemberLapsedNotice;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Stops a member's card when their union did not decide an open re-check in
 * time (MEM-04, S3.16), as 'system': member lapsed, the re-check rejected with
 * RejectReason::RecheckExpired, audited, then a text after commit. Member and
 * card numbers stay as issued; the person can prove membership again.
 * MemberLapsed after commit ends their family members' access (S3.18).
 */
final readonly class LapseMember
{
    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    public function handle(MemberVerification $verification): Member
    {
        return $this->db->transaction(function () use ($verification): Member {
            $locked = ApproveMember::lockOpen($verification);
            if ($locked->method !== VerificationMethod::Recheck) {
                throw new LogicException('Only a re-check lapses a member.');
            }
            $member = Member::query()->withoutGlobalScope(OrgScope::class)->lockForUpdate()->findOrFail($locked->member_id);
            $now = CarbonImmutable::now();

            $member->forceFill(['status' => MemberStatus::Lapsed])->save();
            $locked->forceFill([
                'result' => VerificationResult::Rejected,
                'reason' => RejectReason::RecheckExpired->value,
                'decided_at' => $now,
            ])->save();
            $verification->setRawAttributes($locked->getAttributes(), true);
            ApproveMember::expireEvidence($locked, $now);

            $this->audit->by('system')->record(MembersAuditAction::MEMBER_LAPSED, $member, meta: ['reason' => RejectReason::RecheckExpired->value]);

            $memberId = $member->id;
            $organisationId = $member->organisation_id;
            DB::afterCommit(function () use ($memberId, $organisationId): void {
                MemberLapsed::dispatch($memberId);
                ApproveMember::forgetCounts($organisationId);
                Member::query()->withoutGlobalScope(OrgScope::class)->with('user')->find($memberId)?->user?->notify(new MemberLapsedNotice($memberId));
            });

            return $member;
        });
    }
}
