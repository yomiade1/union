<?php

declare(strict_types=1);

namespace Modules\Members\Listeners;

use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Members\Events\AccountDeleted;
use Modules\Members\Events\MemberLapsed;
use Modules\Members\Models\Member;
use Modules\Members\Models\Referral;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A referrer who lapsed (S3.19) has their joined referrals voided
 * (`referrer_ended`); one who deleted their account (S3.21) has them voided
 * with `account_deleted`. Confirmed rows keep their reward.
 */
final class VoidReferrals
{
    public function handle(MemberLapsed|AccountDeleted $event): void
    {
        if ($event instanceof AccountDeleted) {
            $memberId = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $event->userId)->value('id');
            if (is_int($memberId)) {
                self::void($memberId, ReferralVoid::AccountDeleted);
            }

            return;
        }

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
