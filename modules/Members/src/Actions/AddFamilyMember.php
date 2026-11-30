<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use App\Support\Phone\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Data\FamilyInvite;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Exceptions\FamilyRefused;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Members\Notifications\FamilyInvitedNotice;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A confirmed member adds a family member by phone (MEM-05, ADR-035), up to
 * `members.family_max` at the member's organisation (0 = off). Only the phone's
 * hash is stored. A removed row for the same phone is used again. Audited without
 * the name or phone; the number gets a text after commit (no link path).
 */
final readonly class AddFamilyMember
{
    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws FamilyRefused
     */
    public function handle(Member $member, FamilyInvite $invite): Dependant
    {
        $name = trim($invite->name);
        if ($name === '' || mb_strlen($name) > FamilyInvite::NAME_MAX) {
            throw new InvalidArgumentException('A family member needs a name of 1 to 80 characters.');
        }
        if ($invite->phone->region() !== PhoneNumber::DEFAULT_REGION || ! $invite->phone->isMobile()) {
            throw new InvalidArgumentException('A family member needs a Nigerian mobile number.');
        }
        $max = self::max($member);
        if ($max === 0) {
            throw new FamilyRefused(FamilyRefused::FAMILY_OFF);
        }

        $hash = $invite->phone->hash();

        $dependant = $this->db->transaction(function () use ($member, $invite, $name, $hash, $max): Dependant {
            // One addition at a time per member, so two forms cannot pass the limit together.
            $locked = Member::query()->withoutGlobalScope(OrgScope::class)->lockForUpdate()->findOrFail($member->id);
            $user = $locked->user()->firstOrFail();

            if (Dependant::query()->where('member_id', $locked->id)->live()->count() >= $max) {
                throw new FamilyRefused(FamilyRefused::LIMIT_REACHED);
            }
            if ($user->phone_hash === $hash) {
                throw new FamilyRefused(FamilyRefused::OWN_PHONE);
            }
            if (self::phoneIsMember($hash)) {
                throw new FamilyRefused(FamilyRefused::PHONE_IS_MEMBER);
            }
            if (Dependant::query()->where('phone_hash', $hash)->live()->exists()) {
                throw new FamilyRefused(FamilyRefused::PHONE_TAKEN);
            }

            $dependant = Dependant::query()->where('member_id', $locked->id)->where('phone_hash', $hash)->first() ?? new Dependant;
            $dependant->forceFill([
                'member_id' => $locked->id,
                'user_id' => null,
                'name' => $name,
                'phone_hash' => $hash,
                'relation' => $invite->relation,
                'status' => DependantStatus::Invited,
                'invited_at' => CarbonImmutable::now(),
                'activated_at' => null,
                'removed_at' => null,
                'removed_reason' => null,
            ])->save();

            $this->audit->by($user)->record(MembersAuditAction::DEPENDANT_ADDED, $dependant, meta: ['relation' => $invite->relation->value]);

            return $dependant;
        });

        $e164 = $invite->phone->e164();
        $dependantId = $dependant->id;
        DB::afterCommit(function () use ($e164, $dependantId): void {
            Notification::route('sms', $e164)->notify(new FamilyInvitedNotice($dependantId));
        });

        return $dependant;
    }

    /**
     * Family members allowed at the member's organisation; 0 means family members are off.
     */
    public static function max(Member $member): int
    {
        $max = setting('members.family_max', $member->organisation);

        return is_int($max) && $max > 0 ? $max : 0;
    }

    /**
     * Whether the phone belongs to someone with their own pending, confirmed or lapsed member record.
     */
    private static function phoneIsMember(string $hash): bool
    {
        $userId = User::query()->where('phone_hash', $hash)->value('id');

        return $userId !== null && Member::query()->withoutGlobalScope(OrgScope::class)
            ->where('user_id', $userId)
            ->whereIn('status', [MemberStatus::Pending, MemberStatus::Verified, MemberStatus::Retired, MemberStatus::Lapsed])
            ->exists();
    }
}
