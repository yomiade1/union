<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Events\MemberVerified;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Notifications\MemberVerifiedNotice;
use Modules\Members\Support\MembershipCounts;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;
use Modules\Orgs\Support\OrgAccess;

/**
 * Confirms a member from an open verification (MEM-02, UNI-02): status verified
 * (or retired), member and card numbers issued, the next re-check date set,
 * audited, then MemberVerified and a text after commit. A person deciding needs
 * members.approvals.manage at the member's organisation; 'system' is the
 * matcher (SubmitStaffNumber, RematchAfterListChange). Evidence (a payslip
 * photo) is set to expire after the retention period.
 */
final readonly class ApproveMember
{
    public function __construct(private ConnectionInterface $db, private Audit $audit, private IssueMemberNumbers $numbers) {}

    /**
     * @throws AuthorizationException
     * @throws ProofRefused when a confirmed member of the union already has the staff number
     */
    public function handle(User|string $actor, MemberVerification $verification, ?string $note = null, bool $asRetired = false): Member
    {
        self::authorise($actor, $verification);

        $member = $this->db->transaction(function () use ($actor, $verification, $note, $asRetired): Member {
            $locked = self::lockOpen($verification);
            $member = Member::query()->withoutGlobalScope(OrgScope::class)->lockForUpdate()->findOrFail($locked->member_id);

            $inUse = $member->staff_no_hash !== null && Member::query()->withoutGlobalScope(OrgScope::class)
                ->where('union_id', $member->union_id)->where('staff_no_hash', $member->staff_no_hash)
                ->whereIn('status', [MemberStatus::Verified, MemberStatus::Retired])
                ->whereKeyNot($member->id)->exists();
            if ($inUse) {
                throw new ProofRefused(ProofRefused::STAFF_NO_IN_USE);
            }

            $now = CarbonImmutable::now();
            $months = (int) setting('members.recheck_months', $member->organisation);
            // A re-check keeps a retired member retired (S3.16).
            $retired = $asRetired || $locked->reason === MatchReason::RetiredOnList->value
                || ($locked->method === VerificationMethod::Recheck && $member->status === MemberStatus::Retired);

            $member->forceFill([
                'status' => $retired ? MemberStatus::Retired : MemberStatus::Verified,
                'verified_at' => $now,
                'verified_method' => $locked->method,
                'verified_by_user_id' => $actor instanceof User ? $actor->id : null,
                'recheck_due_at' => $months > 0 ? $now->addMonths($months) : null,
            ])->save();
            $this->numbers->handle($member);

            $locked->forceFill([
                'result' => VerificationResult::Approved,
                'reviewer_id' => $actor instanceof User ? $actor->id : null,
                'decided_at' => $now,
                'note' => self::note($note),
            ])->save();
            $verification->setRawAttributes($locked->getAttributes(), true);
            self::expireEvidence($locked, $now);

            $this->audit->by($actor)->record(MembersAuditAction::MEMBER_VERIFIED, $member, meta: [
                'method' => $locked->method->value,
                'reason' => $locked->reason,
            ]);

            $memberId = $member->id;
            $organisationId = $member->organisation_id;
            DB::afterCommit(function () use ($memberId, $organisationId): void {
                MemberVerified::dispatch($memberId);
                ApproveMember::forgetCounts($organisationId);
                Member::query()->withoutGlobalScope(OrgScope::class)->with('user')->find($memberId)?->user?->notify(new MemberVerifiedNotice($memberId));
            });

            return $member;
        });

        return $member;
    }

    /**
     * Forgets the dashboard figures of the member's organisation and those above it (after commit).
     */
    public static function forgetCounts(int $organisationId): void
    {
        $organisation = Organisation::unscoped()->find($organisationId);
        if ($organisation instanceof Organisation) {
            app(MembershipCounts::class)->forget($organisation);
        }
    }

    /**
     * @throws AuthorizationException
     */
    public static function authorise(User|string $actor, MemberVerification $verification): void
    {
        if (! $actor instanceof User) {
            return;
        }

        $organisation = $verification->organisation;
        if (! $organisation instanceof Organisation || ! OrgAccess::allows($actor, 'members.approvals.manage', $organisation)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
    }

    /**
     * The verification, locked, while it is still open.
     */
    public static function lockOpen(MemberVerification $verification): MemberVerification
    {
        $locked = MemberVerification::query()->withoutGlobalScope(OrgScope::class)->lockForUpdate()->findOrFail($verification->id);
        if (! $locked->isOpen()) {
            throw new LogicException('Only an open verification can be decided.');
        }

        return $locked;
    }

    /**
     * A decided verification's evidence (a payslip photo) is deleted
     * members.verification.payslip_retention_days after the decision (SECURITY §6).
     */
    public static function expireEvidence(MemberVerification $verification, CarbonImmutable $decidedAt): void
    {
        if ($verification->evidence_media_id === null) {
            return;
        }

        $days = setting('members.verification.payslip_retention_days');
        $verification->evidence?->expireAt($decidedAt->addDays(is_int($days) && $days > 0 ? $days : 30));
    }

    public static function note(?string $note): ?string
    {
        $note = $note === null ? '' : trim($note);

        return $note === '' ? null : mb_substr($note, 0, 500);
    }
}
