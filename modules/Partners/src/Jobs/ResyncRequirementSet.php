<?php

declare(strict_types=1);

namespace Modules\Partners\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Notifications\RequirementAdded;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerRoles;

/**
 * After a requirement set changes (S4.10, ADR-039): runs
 * SyncPartnerRequirements for every partner the set matches now, and every
 * partner holding a row from the set (so rows it no longer asks for stop
 * applying), 200 at a time. Owners of a live partner that got new needed tasks
 * are told the task names and the due date. The lock is released when the job
 * starts, so a change made while it runs queues another run.
 */
final class ResyncRequirementSet implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const int CHUNK = 200;

    public int $timeout = 900;

    public function __construct(public readonly int $setId)
    {
        $this->onQueue('bulk');
    }

    public function uniqueId(): string
    {
        return (string) $this->setId;
    }

    public function handle(SyncPartnerRequirements $sync, RequirementResolver $resolver): void
    {
        $set = RequirementSet::query()->find($this->setId);
        if ($set === null) {
            return;
        }

        $this->partners($set)->chunkById(self::CHUNK, function (Collection $partners) use ($sync, $resolver): void {
            foreach ($partners as $partner) {
                $added = $sync->handle($partner);
                if ($added === [] || ! $partner->isLive()) {
                    continue;
                }
                $this->tellOwners($partner, $added, $resolver);
            }
        });
    }

    /**
     * Partners the set matches now, or that hold a row of one of its requirements.
     *
     * @return Builder<Partner>
     */
    private function partners(RequirementSet $set): Builder
    {
        $applies = $set->applies_to;
        $list = fn (string $name): array => $applies[$name] ?? [];

        $query = Partner::query()->withoutGlobalScope(PartnerScope::class);
        if ($list('types') === [] && $list('categories') === [] && $list('tiers') === [] && $list('states') === []) {
            return $query; // the set applies to everyone
        }

        return $query
            ->where(function (Builder $query) use ($set, $list): void {
                $query->where(function (Builder $match) use ($list): void {
                    if ($list('types') !== []) {
                        $match->whereIn('type_term_id', fn ($q) => $q->select('id')->from('terms')->where('taxonomy', 'partner_type')->whereIn('slug', $list('types')));
                    }
                    if ($list('categories') !== []) {
                        $match->whereIn('category_term_id', fn ($q) => $q->select('id')->from('terms')->where('taxonomy', 'partner_category')->whereIn('slug', $list('categories')));
                    }
                    if ($list('tiers') !== []) {
                        $match->whereIn('tier', $list('tiers'));
                    }
                    if ($list('states') !== []) {
                        $match->whereIn('state', $list('states'));
                    }
                })->orWhereIn('id', fn ($q) => $q->select('partner_id')->from('partner_requirements')
                    ->whereIn('requirement_id', fn ($r) => $r->select('id')->from('requirements')->where('requirement_set_id', $set->id)));
            });
    }

    /**
     * @param  list<string>  $added
     */
    private function tellOwners(Partner $partner, array $added, RequirementResolver $resolver): void
    {
        $labels = [];
        foreach ($resolver->for($partner) as $requirement) {
            if ($requirement->blocking && in_array($requirement->key, $added, true)) {
                $labels[] = $requirement->label();
            }
        }
        if ($labels === []) {
            return;
        }

        $due = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->whereIn('requirement_key', $added)->min('due_at');

        $owners = User::query()
            ->where('type', UserType::Partner)
            ->where('status', UserStatus::Active)
            ->whereIn('id', fn ($q) => $q->select('user_id')->from('partner_user')
                ->where('partner_id', $partner->id)
                ->where('status', PartnerUserStatus::Active->value)
                ->where('role_id', PartnerRoles::find(PartnerRoles::OWNER)->id))
            ->get();

        Notification::send($owners, new RequirementAdded(
            $partner->ulid,
            $partner->trading_name,
            $labels,
            is_string($due) ? CarbonImmutable::parse($due)->toIso8601String() : null,
        ));
    }
}
