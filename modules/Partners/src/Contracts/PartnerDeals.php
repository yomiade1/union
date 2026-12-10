<?php

declare(strict_types=1);

namespace Modules\Partners\Contracts;

use Illuminate\Contracts\Support\Htmlable;
use Modules\Partners\Models\Partner;

/**
 * What Partners shows about a partner's deals without knowing the Offers module
 * (S5.04, ADR-044). Bound to NoDealsYet; Offers binds its own (S5.13).
 */
interface PartnerDeals
{
    /**
     * A preview of the partner's first deals for the reviewer, or null when it has none.
     */
    public function firstDealsPreview(Partner $partner): ?Htmlable;
}
