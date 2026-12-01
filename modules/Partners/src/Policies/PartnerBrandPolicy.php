<?php

declare(strict_types=1);

namespace Modules\Partners\Policies;

use Modules\Identity\Models\User;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;

/**
 * A partner's brands: seen by whoever may see the partner; added, changed and
 * removed with partners.brands.manage at the partner, or by staff with
 * partners.partners.manage (ADR-038).
 */
final class PartnerBrandPolicy
{
    public const string MANAGE = 'partners.brands.manage';

    public function view(User $user, PartnerBrand $brand): bool
    {
        $partner = PartnerPolicy::owner($brand->partner_id);

        return $partner !== null && (new PartnerPolicy)->view($user, $partner);
    }

    public function create(User $user, Partner $partner): bool
    {
        return PartnerPolicy::changes($user, self::MANAGE, $partner);
    }

    public function update(User $user, PartnerBrand $brand): bool
    {
        $partner = PartnerPolicy::owner($brand->partner_id);

        return $partner !== null && PartnerPolicy::changes($user, self::MANAGE, $partner);
    }

    public function delete(User $user, PartnerBrand $brand): bool
    {
        return $this->update($user, $brand);
    }
}
