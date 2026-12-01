<?php

declare(strict_types=1);

namespace Modules\Members\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A member was not confirmed, sent after the decision is committed. Carries the member id only.
 */
final readonly class MemberRejected
{
    use Dispatchable;

    public function __construct(public int $memberId) {}
}
