<?php

declare(strict_types=1);

namespace Modules\Offers\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deal was paused or ended (S5.12; S5.21 tells the members who saved it).
 */
final readonly class OfferStopped
{
    use Dispatchable;

    public function __construct(public int $offerId, public string $status) {}
}
