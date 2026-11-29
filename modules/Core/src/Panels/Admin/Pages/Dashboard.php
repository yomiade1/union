<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The admin home. Widgets come from the module manifests (`widgets.admin`).
 */
final class Dashboard extends BaseDashboard
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.dashboard';

    public function getTitle(): string
    {
        return __('core.panels.dashboard.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.dashboard.title');
    }
}
