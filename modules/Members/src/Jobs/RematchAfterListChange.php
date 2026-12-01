<?php

declare(strict_types=1);

namespace Modules\Members\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Members\Actions\ApproveMember;
use Modules\Members\Actions\CountListMatches;
use Modules\Members\Actions\RecheckMember;
use Modules\Members\Enums\MatchOutcome;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Matching\MatchInput;
use Modules\Members\Matching\MatchRules;
use Modules\Members\Matching\MemberMatcher;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberList;
use Modules\Members\Models\MemberVerification;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Runs after a list comes into use (ADR-031). First re-matches the people in
 * the list's tree who are waiting because no list held them (no_list,
 * not_on_list); an approve outcome confirms them as 'system'. Then, when
 * members.recheck_on_list_upload is on at the list's organisation, checks again
 * the confirmed members of the tree who were confirmed from a list (S3.16).
 * Then counts how many people on the list have joined.
 */
final class RematchAfterListChange implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const int CHUNK = 200;

    /** Reasons that a new list can change. Others (a surname mismatch) wait for a person. */
    public const array REMATCH = [MatchReason::NotOnList, MatchReason::NoList];

    public int $timeout = 900;

    public function __construct(public readonly int $listId)
    {
        $this->onQueue('bulk');
    }

    public function uniqueId(): string
    {
        return (string) $this->listId;
    }

    public function handle(CountListMatches $count, MemberMatcher $matcher, ApproveMember $approve, RecheckMember $recheck): void
    {
        $list = MemberList::query()->withoutGlobalScope(OrgScope::class)->find($this->listId);
        $organisation = $list?->organisation;
        if ($list === null || $list->status !== MemberListStatus::Active || ! $organisation instanceof Organisation) {
            return;
        }

        $this->rematch($organisation, $matcher, $approve);
        if (setting('members.recheck_on_list_upload', $organisation) !== false) {
            $this->recheck($organisation, $recheck);
        }

        $count->handle($list);
    }

    private function recheck(Organisation $organisation, RecheckMember $recheck): void
    {
        Member::query()->withoutGlobalScope(OrgScope::class)
            ->whereIn('status', [MemberStatus::Verified, MemberStatus::Retired])
            ->whereIn('verified_method', RecheckMember::LIST_METHODS)
            ->whereIn('organisation_id', Organisation::unscoped()->withinTree($organisation)->select('id'))
            ->with(['organisation', 'union'])
            ->chunkById(self::CHUNK, function (Collection $members) use ($recheck): void {
                foreach ($members as $member) {
                    /** @var Member $member */
                    $recheck->handle($member, RecheckMember::LIST);
                }
            });
    }

    private function rematch(Organisation $organisation, MemberMatcher $matcher, ApproveMember $approve): void
    {
        MemberVerification::query()->withoutGlobalScope(OrgScope::class)
            ->where('result', VerificationResult::Review)
            ->whereIn('reason', array_map(fn (MatchReason $reason): string => $reason->value, self::REMATCH))
            ->whereIn('organisation_id', Organisation::unscoped()->withinTree($organisation)->select('id'))
            ->with(['member.union', 'member.organisation'])
            ->chunkById(self::CHUNK, function (Collection $verifications) use ($matcher, $approve): void {
                foreach ($verifications as $verification) {
                    /** @var MemberVerification $verification */
                    $this->rematchOne($verification, $matcher, $approve);
                }
            });
    }

    private function rematchOne(MemberVerification $verification, MemberMatcher $matcher, ApproveMember $approve): void
    {
        $member = $verification->member;
        $union = $member?->union;
        $organisation = $member?->organisation;
        if (! $member instanceof Member || ! $union instanceof Organisation || ! $organisation instanceof Organisation || $member->staff_no_hash === null) {
            return;
        }

        $firstName = $member->meta['first_name'] ?? null;
        $result = $matcher->match(
            new MatchInput($union, $organisation, $member->staff_no_hash, (string) $member->surname, is_string($firstName) ? $firstName : null, $member->id),
            MatchRules::at($organisation),
        );
        if ($result->outcome !== MatchOutcome::Approve) {
            return;
        }

        $verification->forceFill(['reason' => $result->reason->value, 'member_list_row_id' => $result->row?->id])->save();

        try {
            $approve->handle('system', $verification, asRetired: $result->asRetired);
        } catch (ProofRefused) {
            // Someone else was confirmed with this number since: the union decides.
            $verification->forceFill(['reason' => MatchReason::StaffNoInUse->value])->save();
        }
    }
}
