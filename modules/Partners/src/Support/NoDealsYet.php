<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Illuminate\Contracts\Support\Htmlable;
use Modules\Partners\Contracts\PartnerDeals;
use Modules\Partners\Models\Partner;

/**
 * PartnerDeals before the Offers module fills it (S5.04): no deals.
 */
final class NoDealsYet implements PartnerDeals
{
    public function firstDealsPreview(Partner $partner): ?Htmlable
    {
        return null;
    }
}
