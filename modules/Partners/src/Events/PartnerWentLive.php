<?php

declare(strict_types=1);

namespace Modules\Partners\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A partner was approved and went live (S5.05 ApprovePartner), sent after
 * commit. Carries the partner id only. Offers listens (S5.14).
 */
final readonly class PartnerWentLive
{
    use Dispatchable;

    public function __construct(public int $partnerId) {}
}
