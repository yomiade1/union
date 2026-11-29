<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Widgets;

use Filament\Widgets\Widget;
use Modules\Identity\Models\User;

/**
 * Placeholder for system health on the dashboard; the checks arrive in S1.14.
 */
final class SystemStatusWidget extends Widget
{
    protected string $view = 'core::panels.system-status';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.health.view');
    }
}
