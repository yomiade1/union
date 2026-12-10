<?php

declare(strict_types=1);

namespace Modules\Offers\Policies;

use App\Support\Permissions\PlatformPermission;
use Modules\Identity\Models\User;
use Modules\Offers\Models\Offer;
use Modules\Partners\Models\Partner;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Support\PartnerAccess;

/**
 * Deals (S5.10, ADR-044): the partner's people see them; offers.deals.manage
 * at the partner adds and changes them; staff see them with
 * offers.offers.view and change them with offers.offers.manage.
 */
final class OfferPolicy
{
    public const string MANAGE = 'offers.deals.manage';

    public const string STAFF_VIEW = 'offers.offers.view';

    public const string STAFF_MANAGE = 'offers.offers.manage';

    public function view(User $user, Offer $offer): bool
    {
        $partner = PartnerPolicy::owner($offer->partner_id);

        return ($partner !== null && PartnerAccess::canEnter($user, $partner)) || PlatformPermission::check($user, self::STAFF_VIEW);
    }

    public function create(User $user, Partner $partner): bool
    {
        return PartnerAccess::allows($user, self::MANAGE, $partner) || PlatformPermission::check($user, self::STAFF_MANAGE);
    }

    public function update(User $user, Offer $offer): bool
    {
        $partner = PartnerPolicy::owner($offer->partner_id);

        return ($partner !== null && PartnerAccess::allows($user, self::MANAGE, $partner)) || PlatformPermission::check($user, self::STAFF_MANAGE);
    }

    public function delete(User $user, Offer $offer): bool
    {
        return $this->update($user, $offer);
    }
}
