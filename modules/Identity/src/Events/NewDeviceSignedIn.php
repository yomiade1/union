<?php

declare(strict_types=1);

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A member signed in on a browser they had not used before, while they already
 * had another device. Carries ids only.
 */
final readonly class NewDeviceSignedIn
{
    use Dispatchable;

    public function __construct(public int $userId, public int $deviceId) {}
}
