<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Members\Support\MemberAccess;
use Modules\Orgs\Scopes\OrgScope;

/**
 * When a phone a member invited signs in (ADR-035): the invited row gets the user
 * and becomes active, while the member who added them is confirmed. A person with
 * their own member record (anything but rejected) is not claimed.
 */
final readonly class ClaimFamilyInvite
{
    public function __construct(private ConnectionInterface $db) {}

    public function handle(User $user): ?Dependant
    {
        if ($user->type !== UserType::Member || $user->phone_hash === null) {
            return null;
        }

        $own = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $user->id)->first(['id', 'status']);
        if ($own !== null && $own->status !== MemberStatus::Rejected) {
            return null;
        }

        $claimed = $this->db->transaction(function () use ($user): ?Dependant {
            $dependant = Dependant::query()->where('phone_hash', $user->phone_hash)
                ->where('status', DependantStatus::Invited)->lockForUpdate()->first();
            if ($dependant === null || ! $dependant->member?->isConfirmed()) {
                return null;
            }

            $dependant->forceFill([
                'user_id' => $user->id,
                'status' => DependantStatus::Active,
                'activated_at' => CarbonImmutable::now(),
            ])->save();

            return $dependant;
        });

        if ($claimed !== null) {
            MemberAccess::forget($user);
        }

        return $claimed;
    }
}
