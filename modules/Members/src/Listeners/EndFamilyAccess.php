<?php

declare(strict_types=1);

namespace Modules\Members\Listeners;

use Modules\Members\Actions\RemoveFamilyMember;
use Modules\Members\Enums\DependantRemoval;
use Modules\Members\Events\AccountDeleted;
use Modules\Members\Events\MemberLapsed;
use Modules\Members\Events\MemberRejected;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A member who lapsed or was rejected, or deleted their account (S3.21, found
 * by user id), ends every live family member's access (`member_ended`,
 * ADR-035). After a lapse or rejection nothing happens if the member is
 * confirmed again by the time this runs; a deletion always ends it.
 */
final readonly class EndFamilyAccess
{
    public function __construct(private RemoveFamilyMember $remove) {}

    public function handle(MemberLapsed|MemberRejected|AccountDeleted $event): void
    {
        $query = Member::query()->withoutGlobalScope(OrgScope::class);
        $member = $event instanceof AccountDeleted
            ? $query->where('user_id', $event->userId)->first()
            : $query->find($event->memberId);
        if ($member === null || (! $event instanceof AccountDeleted && $member->isConfirmed())) {
            return;
        }

        Dependant::query()->where('member_id', $member->id)->live()->get()
            ->each(fn (Dependant $dependant) => $this->remove->handle($member, $dependant, DependantRemoval::MemberEnded));
    }
}
