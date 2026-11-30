<?php

declare(strict_types=1);

namespace Modules\Members\Listeners;

use Modules\Members\Actions\RemoveFamilyMember;
use Modules\Members\Enums\DependantRemoval;
use Modules\Members\Events\MemberLapsed;
use Modules\Members\Events\MemberRejected;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A member who lapsed or was rejected (and, from S3.21, deleted their account)
 * ends every live family member's access (`member_ended`, ADR-035). Nothing
 * happens if the member is confirmed again by the time this runs.
 */
final readonly class EndFamilyAccess
{
    public function __construct(private RemoveFamilyMember $remove) {}

    public function handle(MemberLapsed|MemberRejected $event): void
    {
        $member = Member::query()->withoutGlobalScope(OrgScope::class)->find($event->memberId);
        if ($member === null || $member->isConfirmed()) {
            return;
        }

        Dependant::query()->where('member_id', $member->id)->live()->get()
            ->each(fn (Dependant $dependant) => $this->remove->handle($member, $dependant, DependantRemoval::MemberEnded));
    }
}
