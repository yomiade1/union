<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A person's member record and standing (ADR-030). Member pages decide what to
 * show from the standing, never from the row directly. Both answers are kept on
 * the current request, so a page asks the database once.
 */
final class MemberAccess
{
    public const string STANDING = 'members.standing';

    public const string MEMBER = 'members.member';

    public const string FAMILY = 'members.family';

    public static function standing(User $user): MemberStanding
    {
        $request = self::request();
        /** @var array<int, MemberStanding> $known */
        $known = $request->attributes->get(self::STANDING, []);
        if (isset($known[$user->id])) {
            return $known[$user->id];
        }

        $member = self::member($user);
        $standing = match ($member?->status) {
            null => MemberStanding::None,
            MemberStatus::Pending => MemberStanding::Pending,
            MemberStatus::Rejected => MemberStanding::Rejected,
            MemberStatus::Verified => MemberStanding::Verified,
            MemberStatus::Retired => Member::retiredAccess($member->organisation) ? MemberStanding::Verified : MemberStanding::Lapsed,
            MemberStatus::Lapsed => MemberStanding::Lapsed,
        };
        // A family member (S3.18, ADR-035): no record of their own, or a rejected one.
        if (in_array($standing, [MemberStanding::None, MemberStanding::Rejected], true) && self::familyOf($user) !== null) {
            $standing = MemberStanding::Family;
        }

        $known[$user->id] = $standing;
        $request->attributes->set(self::STANDING, $known);

        return $standing;
    }

    /**
     * The person's member record, whatever the organisation context (a person always sees their own).
     */
    public static function member(User $user): ?Member
    {
        $request = self::request();
        /** @var array<int, Member|null> $known */
        $known = $request->attributes->get(self::MEMBER, []);
        if (array_key_exists($user->id, $known)) {
            return $known[$user->id];
        }

        $member = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $user->id)->first();
        $known[$user->id] = $member;
        $request->attributes->set(self::MEMBER, $known);

        return $member;
    }

    /**
     * The confirmed member who added this person as an active family member, or null.
     * Only used for the Family standing and its screens: never shows the member's data.
     */
    public static function familyOf(User $user): ?Member
    {
        $request = self::request();
        /** @var array<int, Member|null> $known */
        $known = $request->attributes->get(self::FAMILY, []);
        if (array_key_exists($user->id, $known)) {
            return $known[$user->id];
        }

        $member = Dependant::query()->where('user_id', $user->id)->where('status', DependantStatus::Active)
            ->with('member.user')->first()?->member;
        $known[$user->id] = $member !== null && $member->isConfirmed() ? $member : null;
        $request->attributes->set(self::FAMILY, $known);

        return $known[$user->id];
    }

    /**
     * Forgets what this request knows about the person, after their record changes.
     */
    public static function forget(User $user): void
    {
        $request = self::request();
        foreach ([self::STANDING, self::MEMBER, self::FAMILY] as $key) {
            /** @var array<int, mixed> $known */
            $known = $request->attributes->get($key, []);
            unset($known[$user->id]);
            $request->attributes->set($key, $known);
        }
    }

    private static function request(): Request
    {
        return app('request');
    }
}
