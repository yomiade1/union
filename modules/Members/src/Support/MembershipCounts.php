<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;

/**
 * The union dashboard's membership figures for an organisation's tree (UNI-01):
 * confirmed (verified or retired), waiting (open verifications), matched (confirmed
 * from the list with no person deciding) and confirmed this month (Lagos). Two
 * queries, cached per organisation; ApproveMember and RejectMember forget the
 * member's organisation and everything above it.
 */
final class MembershipCounts
{
    public const int CACHE_SECONDS = 300;

    public function __construct(private Repository $cache) {}

    /**
     * @return array{confirmed: int, waiting: int, matched: int, joined_this_month: int}
     */
    public function for(Organisation $root): array
    {
        /** @var array{confirmed: int, waiting: int, matched: int, joined_this_month: int} */
        return $this->cache->remember(self::key($root->id), self::CACHE_SECONDS, fn (): array => self::count($root));
    }

    /**
     * Forgets the figures of the organisation and its ancestors.
     */
    public function forget(Organisation $organisation): void
    {
        foreach ([...$organisation->ancestorIds(), $organisation->id] as $id) {
            $this->cache->forget(self::key($id));
        }
    }

    public static function key(int $organisationId): string
    {
        return 'members:counts:'.$organisationId;
    }

    /**
     * @return array{confirmed: int, waiting: int, matched: int, joined_this_month: int}
     */
    private static function count(Organisation $root): array
    {
        $tree = Organisation::query()->withoutGlobalScopes()->select('id')->withinTree($root);
        $confirmed = [MemberStatus::Verified->value, MemberStatus::Retired->value];
        $monthStart = CarbonImmutable::now(SubmitStaffNumber::TIMEZONE)->startOfMonth()->utc();

        $members = Member::query()->withoutGlobalScope(OrgScope::class)
            ->whereIn('organisation_id', $tree)
            ->toBase()
            ->selectRaw('count(*) filter (where status in (?, ?)) as confirmed', $confirmed)
            ->selectRaw(
                'count(*) filter (where status in (?, ?) and verified_method = ? and verified_by_user_id is null) as matched',
                [...$confirmed, VerificationMethod::ListMatch->value],
            )
            ->selectRaw('count(*) filter (where status in (?, ?) and verified_at >= ?) as joined_this_month', [...$confirmed, $monthStart])
            ->first();

        $waiting = MemberVerification::query()->withoutGlobalScope(OrgScope::class)
            ->whereIn('organisation_id', $tree)
            ->where('result', VerificationResult::Review)
            ->count();

        return [
            'confirmed' => (int) ($members->confirmed ?? 0),
            'waiting' => $waiting,
            'matched' => (int) ($members->matched ?? 0),
            'joined_this_month' => (int) ($members->joined_this_month ?? 0),
        ];
    }
}
