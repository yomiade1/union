<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Str;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditAction;
use Modules\Identity\Models\User;

/**
 * Turns maintenance mode on or off (core.maintenance.manage). Turning it on makes
 * a new bypass secret, saved in core.maintenance.secret; whoever holds the bypass
 * cookie for it keeps using the site. Works with any maintenance driver; production
 * uses the cache driver so every container sees the same state.
 */
final readonly class ToggleMaintenance
{
    public function __construct(
        private MaintenanceMode $maintenance,
        private UpdateSetting $settings,
        private Audit $audit,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * Returns the bypass secret.
     *
     * @throws AuthorizationException
     */
    public function enable(User $actor): string
    {
        $this->authorise($actor);
        $secret = Str::random(40);

        $this->db->connection()->transaction(function () use ($actor, $secret): void {
            // The secret belongs to the system: the operator needs maintenance rights, not system rights.
            $this->settings->handle('system', 'core.maintenance.secret', $secret);
            $this->audit->by($actor)->recordFor(AuditAction::MAINTENANCE_ENABLED, 'maintenance', null, ['active' => false], ['active' => true]);
        });

        $this->maintenance->activate([
            'except' => [],
            'redirect' => null,
            'retry' => null,
            'refresh' => null,
            'secret' => $secret,
            'status' => 503,
            'template' => null,
        ]);

        return $secret;
    }

    /**
     * @throws AuthorizationException
     */
    public function disable(User $actor): void
    {
        $this->authorise($actor);

        $this->maintenance->deactivate();
        $this->audit->by($actor)->recordFor(AuditAction::MAINTENANCE_DISABLED, 'maintenance', null, ['active' => true], ['active' => false]);
    }

    public function isActive(): bool
    {
        return $this->maintenance->active();
    }

    private function authorise(User $actor): void
    {
        if (! $actor->can('core.maintenance.manage')) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
    }
}
