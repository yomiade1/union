<?php

declare(strict_types=1);

namespace Modules\Core\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A setting was saved. Dispatched after the change commits.
 */
final readonly class SettingChanged
{
    use Dispatchable;

    public function __construct(
        public string $key,
        public string $scopeType,
        public ?int $scopeId,
    ) {}
}
