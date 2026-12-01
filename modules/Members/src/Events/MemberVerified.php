<?php

declare(strict_types=1);

namespace Modules\Members\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A member was confirmed (verified or retired), sent after the decision is committed. Carries the member id only.
 */
final readonly class MemberVerified
{
    use Dispatchable;

    public function __construct(public int $memberId) {}
}
