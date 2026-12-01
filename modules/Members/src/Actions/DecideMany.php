<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Models\MemberVerification;

/**
 * Approve or reject many open verifications at once (UNI-02, S3.12). Each row
 * goes through ApproveMember or RejectMember on its own (own transaction,
 * permission at the row's organisation, audit entry, text). A row someone else
 * decided meanwhile, one the person may not decide, or one refused (a staff
 * number already in use) is skipped and counted.
 */
final readonly class DecideMany
{
    /** The most rows one bulk action may change. */
    public const int MAX = 100;

    /** Reasons a union admin chooses from (the matcher's own no_match and the re-check's are not offered). */
    public const array UNION_REASONS = [RejectReason::NotOnList, RejectReason::DetailsMismatch, RejectReason::PayslipUnclear, RejectReason::NotMember];

    public function __construct(private ApproveMember $approve, private RejectMember $reject) {}

    /**
     * @param  Collection<array-key, MemberVerification>  $verifications
     * @return array{done: int, skipped: int}
     *
     * @throws InvalidArgumentException with more than MAX rows
     */
    public function approve(User $actor, Collection $verifications): array
    {
        return $this->each($verifications, fn (MemberVerification $verification) => $this->approve->handle($actor, $verification));
    }

    /**
     * @param  Collection<array-key, MemberVerification>  $verifications
     * @return array{done: int, skipped: int}
     *
     * @throws InvalidArgumentException with more than MAX rows
     */
    public function reject(User $actor, Collection $verifications, RejectReason $reason, ?string $note): array
    {
        return $this->each($verifications, fn (MemberVerification $verification) => $this->reject->handle($actor, $verification, $reason, $note));
    }

    /**
     * @param  Collection<array-key, MemberVerification>  $verifications
     * @param  callable(MemberVerification): mixed  $decide
     * @return array{done: int, skipped: int}
     */
    private function each(Collection $verifications, callable $decide): array
    {
        if ($verifications->count() > self::MAX) {
            throw new InvalidArgumentException('At most '.self::MAX.' rows can be decided at once.');
        }

        $done = 0;
        $skipped = 0;
        foreach ($verifications as $verification) {
            try {
                $decide($verification);
                $done++;
            } catch (LogicException|AuthorizationException|ProofRefused) {
                $skipped++;
            }
        }

        return ['done' => $done, 'skipped' => $skipped];
    }
}
