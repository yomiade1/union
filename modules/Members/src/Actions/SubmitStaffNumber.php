<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;
use Modules\Identity\Models\User;
use Modules\Members\Data\StaffNumberProof;
use Modules\Members\Enums\MatchOutcome;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Matching\MatchInput;
use Modules\Members\Matching\MatchRules;
use Modules\Members\Matching\MemberMatcher;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\MemberAccess;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;
use Modules\Orgs\Support\UnionSearch;

/**
 * A person proves membership with their staff number and names (MEM-02,
 * MEM-03). Creates or updates their member record (pending), withdraws any open
 * verification, runs the matcher with the rules at their organisation and
 * writes the verification; an approve or reject outcome is decided at once as
 * 'system'. An automatic reject is always RejectReason::NoMatch, so the person
 * never learns whether the number is on the list (ADR-031).
 */
final readonly class SubmitStaffNumber
{
    public const string TIMEZONE = 'Africa/Lagos';

    public const int NAME_MAX = 120;

    public const int SURNAME_MAX = 80;

    public function __construct(
        private ConnectionInterface $db,
        private Cache $cache,
        private UnionSearch $unions,
        private MemberMatcher $matcher,
        private ApproveMember $approve,
        private RejectMember $reject,
    ) {}

    /**
     * @throws ProofRefused
     */
    public function handle(User $user, StaffNumberProof $proof): MemberVerification
    {
        $this->countAttempt($user);

        $union = $this->unions->findById($proof->union->id) ?? throw new ProofRefused(ProofRefused::UNION_NOT_OPEN);
        $organisation = $this->organisation($union, $proof->branch);

        $staffNumber = trim($proof->staffNumber);
        if (StaffNumber::normalise($staffNumber) === '') {
            throw new InvalidArgumentException('A staff number is needed.');
        }

        $verification = $this->db->transaction(function () use ($user, $proof, $union, $organisation, $staffNumber): MemberVerification {
            $member = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $user->id)->lockForUpdate()->first();
            if ($member !== null && in_array($member->status, [MemberStatus::Verified, MemberStatus::Retired], true)) {
                throw new ProofRefused(ProofRefused::ALREADY_CONFIRMED);
            }

            $firstName = self::clean($proof->firstName);
            $surname = mb_substr(self::clean($proof->surname), 0, self::SURNAME_MAX);

            $member ??= new Member;
            $member->forceFill([
                'user_id' => $user->id,
                'organisation_id' => $organisation->id,
                'union_id' => $union->id,
                'staff_no' => $staffNumber,
                'staff_no_hash' => StaffNumber::hash($staffNumber, $union),
                'surname' => $surname,
                'status' => MemberStatus::Pending,
                'meta' => [...$member->meta ?? [], 'first_name' => $firstName],
            ])->save();

            $user->forceFill(['name' => mb_substr(trim($firstName.' '.$surname), 0, self::NAME_MAX)])->save();

            MemberVerification::query()->withoutGlobalScope(OrgScope::class)
                ->where('member_id', $member->id)->where('result', VerificationResult::Review)
                ->update(['result' => VerificationResult::Withdrawn->value, 'decided_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);

            $result = $this->matcher->match(
                new MatchInput($union, $organisation, (string) $member->staff_no_hash, $surname, $firstName, $member->id),
                MatchRules::at($organisation),
            );

            $verification = new MemberVerification;
            $verification->forceFill([
                'member_id' => $member->id,
                'organisation_id' => $organisation->id,
                'method' => VerificationMethod::ListMatch,
                'result' => VerificationResult::Review,
                'reason' => $result->reason->value,
                'member_list_row_id' => $result->row?->id,
            ])->save();

            match ($result->outcome) {
                MatchOutcome::Approve => $this->approve->handle('system', $verification, asRetired: $result->asRetired),
                MatchOutcome::Reject => $this->reject->handle('system', $verification, RejectReason::NoMatch),
                MatchOutcome::Review => null,
            };

            return $verification;
        });

        MemberAccess::forget($user);

        return $verification->refresh();
    }

    /**
     * Counts one proof (staff number or payslip) for the person's Lagos day and refuses past the limit.
     *
     * @throws ProofRefused
     */
    public function countAttempt(User $user): void
    {
        $key = self::attemptKey($user);
        $this->cache->add($key, 0, CarbonImmutable::now()->addDays(2));

        if ((int) $this->cache->increment($key) > (int) setting('members.verification.attempts_per_day')) {
            throw new ProofRefused(ProofRefused::TOO_MANY_TRIES);
        }
    }

    public static function attemptKey(User $user): string
    {
        return 'members:proof:'.$user->ulid.':'.CarbonImmutable::now(self::TIMEZONE)->format('Y-m-d');
    }

    /**
     * The chosen branch (a usable branch of the union), or the union itself.
     */
    private function organisation(Organisation $union, ?Organisation $branch): Organisation
    {
        if ($branch === null) {
            return $union;
        }

        $found = $this->unions->branchesOf($union)->firstWhere('id', $branch->id);
        if (! $found instanceof Organisation) {
            throw new InvalidArgumentException('The branch is not part of the union.');
        }

        return $found;
    }

    private static function clean(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }
}
