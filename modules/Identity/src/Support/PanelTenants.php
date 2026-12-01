<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use Modules\Identity\Contracts\TenantDirectory;

/**
 * Panel id => TenantDirectory (ADR-038). A singleton: module service
 * providers register their panel's directory; User::getTenants() and
 * canAccessTenant() ask it for every panel but `union`.
 */
final class PanelTenants
{
    /** @var array<string, TenantDirectory> */
    private array $directories = [];

    public static function register(string $panelId, TenantDirectory $directory): void
    {
        app(self::class)->directories[$panelId] = $directory;
    }

    public static function for(string $panelId): ?TenantDirectory
    {
        return app(self::class)->directories[$panelId] ?? null;
    }
}
