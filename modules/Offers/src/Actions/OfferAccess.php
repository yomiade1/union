<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Modules\Identity\Models\User;
use Modules\Offers\Models\Offer;
use Modules\Offers\Policies\OfferPolicy;
use Modules\Partners\Models\Partner;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Support\PartnerAccess;

/**
 * The partner-side check every deal action makes (S5.12): offers.deals.manage at the deal's partner.
 */
final class OfferAccess
{
    /**
     * @throws AuthorizationException
     */
    public static function partner(User $actor, Offer $offer): Partner
    {
        $partner = PartnerPolicy::owner($offer->partner_id);
        if ($partner === null || ! PartnerAccess::allows($actor, OfferPolicy::MANAGE, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        return $partner;
    }
}
