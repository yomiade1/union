<?php

declare(strict_types=1);

namespace Modules\Members\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Members\Actions\LapseMember;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\MemberVerification;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Daily (MEM-04 re-check): an open re-check older than members.recheck_grace_days
 * (read at the member's organisation) stops the member's card (LapseMember).
 * Safe to repeat: a lapsed member's re-check is decided.
 */
final class LapseOverdueRechecks implements ShouldQueue
{
    use Queueable;

    public const int CHUNK = 200;

    /** The smallest grace the setting allows: nothing younger can be overdue. */
    public const int MIN_GRACE_DAYS = 7;

    public int $timeout = 1800;

    public function __construct()
    {
        $this->onQueue('bulk');
    }

    public function handle(LapseMember $lapse): void
    {
        $now = CarbonImmutable::now();

        MemberVerification::query()->withoutGlobalScope(OrgScope::class)
            ->where('method', VerificationMethod::Recheck)
            ->where('result', VerificationResult::Review)
            ->where('created_at', '<=', $now->subDays(self::MIN_GRACE_DAYS))
            ->with('member.organisation')
            ->chunkById(self::CHUNK, function (Collection $verifications) use ($lapse, $now): void {
                foreach ($verifications as $verification) {
                    /** @var MemberVerification $verification */
                    $days = setting('members.recheck_grace_days', $verification->member?->organisation);
                    $days = is_int($days) && $days > 0 ? $days : 30;
                    if ($verification->created_at !== null && $verification->created_at->lessThanOrEqualTo($now->subDays($days))) {
                        $lapse->handle($verification);
                    }
                }
            });
    }
}
