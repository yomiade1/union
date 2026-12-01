<?php

declare(strict_types=1);

namespace Modules\Partners\Policies;

use Modules\Identity\Models\User;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;

/**
 * A partner's locations: seen by whoever may see the partner; added, changed
 * and closed with partners.locations.manage at the partner, or by staff with
 * partners.partners.manage (ADR-038).
 */
final class PartnerLocationPolicy
{
    public const string MANAGE = 'partners.locations.manage';

    public function view(User $user, PartnerLocation $location): bool
    {
        $partner = PartnerPolicy::owner($location->partner_id);

        return $partner !== null && (new PartnerPolicy)->view($user, $partner);
    }

    public function create(User $user, Partner $partner): bool
    {
        return PartnerPolicy::changes($user, self::MANAGE, $partner);
    }

    public function update(User $user, PartnerLocation $location): bool
    {
        $partner = PartnerPolicy::owner($location->partner_id);

        return $partner !== null && PartnerPolicy::changes($user, self::MANAGE, $partner);
    }

    public function delete(User $user, PartnerLocation $location): bool
    {
        return $this->update($user, $location);
    }
}
