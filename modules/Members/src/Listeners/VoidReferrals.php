<?php

declare(strict_types=1);

namespace Modules\Members\Listeners;

use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Members\Events\MemberLapsed;
use Modules\Members\Models\Member;
use Modules\Members\Models\Referral;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A referrer who lapsed (S3.19; S3.21 adds account deletion) has their joined
 * referrals voided (`referrer_ended`). Confirmed rows keep their reward.
 */
final class VoidReferrals
{
    public function handle(MemberLapsed $event): void
    {
        $member = Member::query()->withoutGlobalScope(OrgScope::class)->find($event->memberId);
        if ($member === null || $member->isConfirmed()) {
            return;
        }

        self::void($member->id, ReferralVoid::ReferrerEnded);
    }

    public static function void(int $referrerMemberId, ReferralVoid $reason): int
    {
        return Referral::query()->where('referrer_member_id', $referrerMemberId)->where('status', ReferralStatus::Joined)
            ->update(['status' => ReferralStatus::Void, 'void_reason' => $reason, 'updated_at' => now()]);
    }
}
