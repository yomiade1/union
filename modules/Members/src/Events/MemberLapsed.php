<?php

declare(strict_types=1);

namespace Modules\Members\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A member's card stopped (S3.16 LapseMember), sent after commit. Carries the member id only.
 */
final readonly class MemberLapsed
{
    use Dispatchable;

    public function __construct(public int $memberId) {}
}
