<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\Device;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Members\Models\Member;
use Modules\Members\Models\Referral;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Records who referred a person who just sent their proof (S3.19, THREAT-MODEL
 * T15). Ignored (null) when referrals are off, the code is unknown or its member
 * is not confirmed, it is the person's own code, or the person already has a
 * referral. Recorded as void when both people used the same browser or the
 * referrer passed the monthly cap. A person already confirmed (matched on
 * joining) is recorded as confirmed: ConfirmReferral may have run already.
 */
final class AttachReferral
{
    public function handle(Member $referred, string $code): ?Referral
    {
        if (! self::enabled() || preg_match(EnsureReferralCode::PATTERN, $code) !== 1) {
            return null;
        }

        $referrer = Member::query()->withoutGlobalScope(OrgScope::class)->where('referral_code', $code)->first();
        if (! $referrer instanceof Member || ! $referrer->isConfirmed()
            || $referrer->id === $referred->id || $referrer->user_id === $referred->user_id) {
            return null;
        }

        return DB::transaction(function () use ($referrer, $referred): ?Referral {
            // One referral per person, ever: lock the referrer's row so the cap counts one at a time.
            Member::query()->withoutGlobalScope(OrgScope::class)->whereKey($referrer->id)->lockForUpdate()->first();
            if (Referral::query()->where('referred_user_id', $referred->user_id)->exists()) {
                return null;
            }

            $void = match (true) {
                self::sameDevice($referrer->user_id, $referred->user_id) => ReferralVoid::SameDevice,
                self::monthCount($referrer) >= self::maxPerMonth() => ReferralVoid::Cap,
                default => null,
            };
            $confirmed = $void === null && $referred->isConfirmed();

            $referral = new Referral;
            $referral->forceFill([
                'referrer_member_id' => $referrer->id,
                'referred_user_id' => $referred->user_id,
                'status' => $void !== null ? ReferralStatus::Void : ($confirmed ? ReferralStatus::Confirmed : ReferralStatus::Joined),
                'void_reason' => $void,
                'reward_kobo' => self::reward(),
                'confirmed_at' => $confirmed ? now() : null,
            ])->save();

            $referred->forceFill(['referred_by_member_id' => $referrer->id])->save();

            return $referral;
        });
    }

    public static function enabled(): bool
    {
        return setting('members.referrals_enabled') === true;
    }

    public static function reward(): int
    {
        $kobo = setting('members.referral_reward_kobo');

        return is_int($kobo) && $kobo >= 0 ? $kobo : 0;
    }

    private static function maxPerMonth(): int
    {
        $max = setting('members.referral.max_per_month');

        return is_int($max) && $max > 0 ? $max : 1;
    }

    private static function monthCount(Member $referrer): int
    {
        $start = Carbon::now(SubmitStaffNumber::TIMEZONE)->startOfMonth()->utc();

        return Referral::query()->where('referrer_member_id', $referrer->id)->where('created_at', '>=', $start)->count();
    }

    private static function sameDevice(int $referrerUserId, int $referredUserId): bool
    {
        return Device::query()->where('user_id', $referredUserId)
            ->whereIn('device_hash', Device::query()->select('device_hash')->where('user_id', $referrerUserId))
            ->exists();
    }
}
