<?php

declare(strict_types=1);

namespace Modules\Members\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Events\MemberVerified;
use Modules\Members\Models\Member;
use Modules\Members\Models\Referral;
use Modules\Orgs\Scopes\OrgScope;

/**
 * The union confirmed a referred person (S3.19): their joined referral becomes
 * confirmed. A void row stays void. No reward is posted (M6 does that).
 */
final class ConfirmReferral implements ShouldQueue
{
    public string $queue = 'default';

    public function handle(MemberVerified $event): void
    {
        $member = Member::query()->withoutGlobalScope(OrgScope::class)->find($event->memberId);
        if ($member === null || ! $member->isConfirmed()) {
            return;
        }

        Referral::query()->where('referred_user_id', $member->user_id)->where('status', ReferralStatus::Joined)
            ->update(['status' => ReferralStatus::Confirmed, 'confirmed_at' => now(), 'updated_at' => now()]);
    }
}
