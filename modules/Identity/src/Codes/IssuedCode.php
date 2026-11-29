<?php

declare(strict_types=1);

namespace Modules\Identity\Codes;

use Illuminate\Support\Carbon;

/**
 * A code that was sent. Never holds the code itself.
 */
final readonly class IssuedCode
{
    public function __construct(
        public string $ulid,
        public Carbon $expiresAt,
        public Carbon $resendAt,
        public CodeChannel $channel,
    ) {}
}
