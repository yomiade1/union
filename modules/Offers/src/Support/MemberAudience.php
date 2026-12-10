<?php

declare(strict_types=1);

namespace Modules\Offers\Support;

use Modules\Identity\Models\User;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Models\Member;
use Modules\Members\Support\MemberAccess;
use Modules\Orgs\Models\Organisation;

/**
 * The audience of a person for deals (S5.11, OFR-03): a confirmed member (or
 * retired with access) and a family member (by the member who added them) see
 * and use deals; a member still being checked sees them but cannot use them
 * (members.pending.while); anyone else has no audience. One query for the
 * organisations; the state and LGA come from the nearest organisation that
 * has them.
 */
final class MemberAudience
{
    public static function for(User $user): ?Audience
    {
        $standing = MemberAccess::standing($user);
        $member = match ($standing) {
            MemberStanding::Verified, MemberStanding::Pending => MemberAccess::member($user),
            MemberStanding::Family => MemberAccess::familyOf($user),
            default => null,
        };
        if (! $member instanceof Member) {
            return null;
        }

        $organisation = Organisation::unscoped()->find($member->organisation_id);
        if (! $organisation instanceof Organisation) {
            return null;
        }
        $ids = [...$organisation->ancestorIds(), $organisation->id];
        $chain = Organisation::unscoped()->whereKey($ids)->get(['id', 'ulid', 'state', 'lga'])->keyBy('id');

        $state = null;
        $lga = null;
        foreach (array_reverse($ids) as $id) {
            $org = $chain->get($id);
            if ($org instanceof Organisation && $org->state !== null) {
                $state ??= $org->state;
                $lga ??= $org->lga;
            }
        }
        $union = $chain->get($member->union_id);

        return new Audience(
            organisationId: $organisation->id,
            unionId: $member->union_id,
            unionUlid: $union instanceof Organisation ? $union->ulid : '',
            organisationIds: $ids,
            organisationUlids: array_values(array_filter(array_map(fn (int $id): ?string => $chain->get($id)?->ulid, $ids))),
            state: $state,
            lga: $lga,
            canUse: $standing !== MemberStanding::Pending,
        );
    }
}
