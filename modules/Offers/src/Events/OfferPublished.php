<?php

declare(strict_types=1);

namespace Modules\Offers\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deal went live (S5.14 fires it; S5.21 tells members about new deals).
 */
final readonly class OfferPublished
{
    use Dispatchable;

    public function __construct(public int $offerId) {}
}
