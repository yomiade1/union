<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Union\Pages;

use Filament\Facades\Filament;
use Filament\Pages\Dashboard as BaseDashboard;
use Modules\Identity\Models\User;
use Modules\Orgs\Contracts\DashboardFigures;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\NigerianStates;
use Modules\Orgs\Support\OrgAccess;

/**
 * The union portal home for the current organisation (UNI-01): the organisation's
 * name, type and state, the widgets of enabled modules (`widgets.union`), and an
 * empty state until a visible widget has figures (DashboardFigures). Needs
 * orgs.dashboard.view there.
 */
final class Dashboard extends BaseDashboard
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'orgs.union.dashboard';

    protected string $view = 'orgs::panels.union.dashboard';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Organisation && OrgAccess::allows($user, 'orgs.dashboard.view', $tenant);
    }

    public static function getNavigationLabel(): string
    {
        return __('orgs.union.dashboard.nav');
    }

    public function getTitle(): string
    {
        return __('orgs.union.dashboard.nav');
    }

    public function getHeading(): string
    {
        return $this->organisation()->name;
    }

    public function getSubheading(): string
    {
        $org = $this->organisation();

        return $org->state === null
            ? $org->type->label()
            : __('orgs.union.dashboard.type_in_state', ['type' => $org->type->label(), 'state' => NigerianStates::name($org->state)]);
    }

    public function getColumns(): int
    {
        return 1;
    }

    /**
     * True until a visible widget says it has figures for this organisation.
     */
    public function showsEmptyState(): bool
    {
        $organisation = $this->organisation();
        foreach ($this->filterVisibleWidgets($this->getWidgets()) as $widget) {
            $class = $this->normalizeWidgetClass($widget);
            if (is_subclass_of($class, DashboardFigures::class) && $class::hasFigures($organisation)) {
                return false;
            }
        }

        return true;
    }

    public function organisation(): Organisation
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Organisation, 404);

        return $tenant;
    }
}
