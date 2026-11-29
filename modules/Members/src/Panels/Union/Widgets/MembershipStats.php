<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Widgets;

use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Modules\Identity\Models\User;
use Modules\Members\Panels\Union\Resources\ApprovalResource;
use Modules\Members\Panels\Union\Resources\ApprovalResource\Pages\ListApprovals;
use Modules\Members\Support\MembershipCounts;
use Modules\Orgs\Contracts\DashboardFigures;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;

/**
 * Union dashboard figures (UNI-01 in part): confirmed members, waiting (linked to
 * Approvals for a person who decides), joined this month, matched on their own.
 * Needs members.members.view at the tenant. Figures come from MembershipCounts
 * (cached), so the widget does not poll.
 */
final class MembershipStats extends StatsOverviewWidget implements DashboardFigures
{
    public const string PERMISSION = 'members.members.view';

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Organisation && OrgAccess::allows($user, self::PERMISSION, $tenant);
    }

    public static function hasFigures(Organisation $organisation): bool
    {
        return app(MembershipCounts::class)->for($organisation)['confirmed'] > 0;
    }

    protected function getHeading(): string
    {
        return __('members.union.stats.heading');
    }

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $tenant = Filament::getTenant();
        if (! $tenant instanceof Organisation) {
            return [];
        }

        $counts = app(MembershipCounts::class)->for($tenant);
        $waiting = Stat::make(__('members.union.stats.waiting'), number_format($counts['waiting']));
        if (ApprovalResource::mayDecide($tenant)) {
            $waiting->url(ListApprovals::getUrl(tenant: $tenant))
                ->description(__('members.union.stats.waiting_open'));
        }

        return [
            Stat::make(__('members.union.stats.confirmed'), number_format($counts['confirmed'])),
            $waiting,
            Stat::make(__('members.union.stats.joined_this_month'), number_format($counts['joined_this_month'])),
            Stat::make(__('members.union.stats.matched'), number_format($counts['matched'])),
        ];
    }
}
