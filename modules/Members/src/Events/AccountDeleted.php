<?php

declare(strict_types=1);

namespace Modules\Members\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A person asked to delete their account, or it was removed for inactivity
 * (S3.21 DeleteMemberAccount), sent after commit. Carries the user id only.
 */
final readonly class AccountDeleted
{
    use Dispatchable;

    public function __construct(public int $userId) {}
}
