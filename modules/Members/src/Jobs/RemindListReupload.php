<?php

declare(strict_types=1);

namespace Modules\Members\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Models\MemberList;
use Modules\Members\Notifications\MemberListReuploadDue;
use Modules\Members\Policies\MemberListPolicy;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Scopes\OrgScope;
use Modules\Orgs\Support\OrgAccess;

/**
 * Daily (UNI-03 "schedule re-uploads"): the platform cannot fetch lists from a
 * union's systems, so it asks the people who manage lists for a fresh file once
 * a list in use is members.lists.reupload_months old (read at the list's
 * union; 0 = never), and again each period after the last reminder.
 */
final class RemindListReupload implements ShouldQueue
{
    use Queueable;

    public const int CHUNK = 50;

    public function __construct()
    {
        $this->onQueue('bulk');
    }

    public function handle(): void
    {
        $now = CarbonImmutable::now();

        MemberList::query()->withoutGlobalScope(OrgScope::class)
            ->where('status', MemberListStatus::Active)
            ->whereNotNull('effective_at')
            ->chunkById(self::CHUNK, function (Collection $lists) use ($now): void {
                foreach ($lists as $list) {
                    // One lookup per list (a model on its own), so the settings cascade can walk up its parents.
                    $organisation = Organisation::unscoped()->find($list->organisation_id);
                    if ($organisation instanceof Organisation && $this->isDue($list, $organisation, $now)) {
                        $this->remind($list, $organisation, $now);
                    }
                }
            });
    }

    private function isDue(MemberList $list, Organisation $organisation, CarbonImmutable $now): bool
    {
        if ($list->effective_at === null) {
            return false;
        }

        // A union-level setting: read at the list's union (a council or branch list follows its union).
        $months = setting('members.lists.reupload_months', $organisation->union() ?? $organisation);
        if (! is_int($months) || $months <= 0) {
            return false;
        }

        $since = $now->subMonths($months);

        return $list->effective_at->lessThanOrEqualTo($since)
            && ($list->reminded_at === null || $list->reminded_at->lessThanOrEqualTo($since));
    }

    private function remind(MemberList $list, Organisation $organisation, CarbonImmutable $now): void
    {
        $people = User::query()
            ->whereIn('id', OrgUser::query()->withoutGlobalScope(OrgScope::class)->select('user_id')
                ->whereIn('organisation_id', [...$organisation->ancestorIds(), $organisation->id]))
            ->where('type', UserType::Union)
            ->where('status', UserStatus::Active)
            ->get()
            ->filter(fn (User $user): bool => OrgAccess::allows($user, MemberListPolicy::MANAGE, $organisation));

        foreach ($people as $user) {
            $user->notify(new MemberListReuploadDue($list->id));
        }

        $list->forceFill(['reminded_at' => $now])->save();
    }
}
