<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Identity\Models\User;

/**
 * Who may work in which tenants of a Filament panel (ADR-038). A module that
 * owns a panel's tenant model registers one with PanelTenants, so the User
 * model answers Filament's tenancy questions without knowing that module.
 */
interface TenantDirectory
{
    /**
     * The tenants the person may switch between, in menu order.
     *
     * @return Collection<int, covariant Model>
     */
    public function tenantsFor(User $user): Collection;

    /**
     * Checked on every request inside the panel.
     */
    public function canEnter(User $user, Model $tenant): bool;
}
