<?php

declare(strict_types=1);

namespace Modules\Partners\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A partner sent itself for review (S4.10 SubmitPartnerForReview), sent after
 * commit. Carries the partner id only. The review queue listens in M5.
 */
final readonly class PartnerSubmitted
{
    use Dispatchable;

    public function __construct(public int $partnerId) {}
}
