<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Identity\Contracts\TenantDirectory;
use Modules\Identity\Models\User;
use Modules\Partners\Models\Partner;

/**
 * The partner portal's tenants (ADR-038): the person's partners, and
 * partners.portal.access at the one they open.
 */
final class PartnerTenantDirectory implements TenantDirectory
{
    public function tenantsFor(User $user): Collection
    {
        return PartnerAccess::partnersFor($user);
    }

    public function canEnter(User $user, Model $tenant): bool
    {
        return $tenant instanceof Partner && PartnerAccess::canEnter($user, $tenant);
    }
}
