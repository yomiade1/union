<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\MatchOutcome;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Matching\MatchInput;
use Modules\Members\Matching\MatchResult;
use Modules\Members\Matching\MatchRules;
use Modules\Members\Matching\MemberMatcher;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Notifications\RecheckDueNotice;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Checks a confirmed member again (MEM-04 re-check), as 'system': yearly when
 * their recheck_due_at comes (`due`, RecheckDueMembers) or when their union's
 * new list comes into use (`list`, RematchAfterListChange). A member who still
 * matches the list is approved at once with no text and their next check moves
 * on; otherwise an open review (method recheck) waits for the union and the
 * member is texted. The member stays confirmed while it is open;
 * LapseOverdueRechecks stops the card after the grace days.
 */
final readonly class RecheckMember
{
    public const string DUE = 'due';

    public const string LIST = 'list';

    /** Ways of being confirmed that a member list can check again. */
    public const array LIST_METHODS = [VerificationMethod::ListMatch, VerificationMethod::Recheck];

    public function __construct(private ConnectionInterface $db, private Audit $audit, private MemberMatcher $matcher) {}

    public function handle(Member $member, string $source): MemberVerification
    {
        if (! in_array($source, [self::DUE, self::LIST], true)) {
            throw new InvalidArgumentException('A re-check is due or list.');
        }

        return $this->db->transaction(function () use ($member, $source): MemberVerification {
            $locked = Member::query()->withoutGlobalScope(OrgScope::class)->lockForUpdate()->findOrFail($member->id);
            if (! in_array($locked->status, [MemberStatus::Verified, MemberStatus::Retired], true)) {
                throw new LogicException('Only a confirmed member is checked again.');
            }

            $open = MemberVerification::query()->withoutGlobalScope(OrgScope::class)
                ->where('member_id', $locked->id)->where('result', VerificationResult::Review)->first();
            if ($open instanceof MemberVerification) {
                return $open;
            }

            $result = $this->match($locked);
            $verification = new MemberVerification;
            $verification->forceFill([
                'member_id' => $locked->id,
                'organisation_id' => $locked->organisation_id,
                'method' => VerificationMethod::Recheck,
                'result' => VerificationResult::Review,
                'reason' => self::reason($result, $source)->value,
                'member_list_row_id' => $result?->row?->id,
            ]);

            if ($result !== null && $result->outcome === MatchOutcome::Approve) {
                $this->approve($locked, $verification, $result);
            } else {
                $verification->save();
                $memberId = $locked->id;
                DB::afterCommit(function () use ($memberId): void {
                    Member::query()->withoutGlobalScope(OrgScope::class)->with('user')->find($memberId)?->user?->notify(new RecheckDueNotice($memberId));
                });
            }

            $member->setRawAttributes($locked->getAttributes(), true);

            return $verification;
        });
    }

    /**
     * The matcher's answer for a member confirmed from a list, or null (no list to check against).
     */
    private function match(Member $member): ?MatchResult
    {
        $union = $member->union;
        $organisation = $member->organisation;
        if (! in_array($member->verified_method, self::LIST_METHODS, true) || $member->staff_no_hash === null
            || ! $union instanceof Organisation || ! $organisation instanceof Organisation) {
            return null;
        }

        $firstName = $member->meta['first_name'] ?? null;
        $result = $this->matcher->match(
            new MatchInput($union, $organisation, $member->staff_no_hash, (string) $member->surname, is_string($firstName) ? $firstName : null, $member->id),
            MatchRules::at($organisation),
        );

        return $result->reason === MatchReason::NoList ? null : $result;
    }

    private static function reason(?MatchResult $result, string $source): MatchReason
    {
        return match (true) {
            $result === null => MatchReason::RecheckDue,
            $source === self::LIST && $result->reason === MatchReason::NotOnList => MatchReason::NotOnNewList,
            default => $result->reason,
        };
    }

    private function approve(Member $member, MemberVerification $verification, MatchResult $result): void
    {
        $now = CarbonImmutable::now();
        $months = (int) setting('members.recheck_months', $member->organisation);
        $retired = $member->status === MemberStatus::Retired || $result->asRetired || $result->reason === MatchReason::RetiredOnList;

        $verification->forceFill(['result' => VerificationResult::Approved, 'decided_at' => $now])->save();
        $member->forceFill([
            'status' => $retired ? MemberStatus::Retired : MemberStatus::Verified,
            'verified_at' => $now,
            'verified_method' => VerificationMethod::Recheck,
            'verified_by_user_id' => null,
            'recheck_due_at' => $months > 0 ? $now->addMonths($months) : null,
        ])->save();

        $this->audit->by('system')->record(MembersAuditAction::MEMBER_VERIFIED, $member, meta: [
            'method' => VerificationMethod::Recheck->value,
            'reason' => $verification->reason,
        ]);

        $organisationId = $member->organisation_id;
        DB::afterCommit(fn () => ApproveMember::forgetCounts($organisationId));
    }
}
