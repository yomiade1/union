<?php

declare(strict_types=1);

namespace Modules\Members\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Members\Actions\RecheckMember;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\Member;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Daily (MEM-04 re-check): every confirmed member whose recheck_due_at has come
 * and who has no open review is checked again (RecheckMember, source `due`).
 * Safe to repeat: a member with an open review is skipped, an approved one has
 * a new date. members.recheck_months 0 at the member's organisation means never.
 */
final class RecheckDueMembers implements ShouldQueue
{
    use Queueable;

    public const int CHUNK = 500;

    public int $timeout = 1800;

    public function __construct(public readonly int $chunk = self::CHUNK)
    {
        $this->onQueue('bulk');
    }

    public function handle(RecheckMember $recheck): void
    {
        Member::query()->withoutGlobalScope(OrgScope::class)
            ->whereIn('status', [MemberStatus::Verified, MemberStatus::Retired])
            ->whereNotNull('recheck_due_at')
            ->where('recheck_due_at', '<=', CarbonImmutable::now())
            ->whereNotExists(fn (QueryBuilder $open) => $open->from('member_verifications')
                ->whereColumn('member_verifications.member_id', 'members.id')
                ->where('member_verifications.result', VerificationResult::Review->value))
            ->with(['organisation', 'union'])
            ->chunkById($this->chunk, function (Collection $members) use ($recheck): void {
                foreach ($members as $member) {
                    /** @var Member $member */
                    if ((int) setting('members.recheck_months', $member->organisation) > 0) {
                        $recheck->handle($member, RecheckMember::DUE);
                    }
                }
            });
    }
}
