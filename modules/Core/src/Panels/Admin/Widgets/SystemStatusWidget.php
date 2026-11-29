<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Widgets;

use Filament\Widgets\Widget;
use Modules\Core\Health\HealthRunner;
use Modules\Core\Health\HealthStatus;
use Modules\Identity\Models\User;

/**
 * Dashboard "System status": the worst health status and the checks that are not ok.
 */
final class SystemStatusWidget extends Widget
{
    protected string $view = 'core::panels.system-status';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.health.view');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $results = app(HealthRunner::class)->latest()['results'];
        $failing = [];
        foreach ($results as $name => $result) {
            if ($result->status !== HealthStatus::Ok) {
                $failing[] = ['label' => (string) __('core.health.checks.'.$name), 'status' => $result->status->value, 'message' => $result->text()];
            }
        }

        return [
            'worst' => HealthRunner::worst($results)->value,
            'failing' => $failing,
            'healthUrl' => url('/admin/health'),
        ];
    }
}
