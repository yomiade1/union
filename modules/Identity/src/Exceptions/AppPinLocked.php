<?php

declare(strict_types=1);

namespace Modules\Identity\Exceptions;

use RuntimeException;

/**
 * Too many wrong app PINs: no PIN is checked for $retryAfter more seconds.
 */
final class AppPinLocked extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('App PIN locked.');
    }

    /** Whole minutes left, at least 1, for core.errors.too_many_tries. */
    public function minutes(): int
    {
        return max(1, (int) ceil($this->retryAfter / 60));
    }
}
