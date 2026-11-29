<?php

declare(strict_types=1);

namespace Modules\Identity\Codes;

use RuntimeException;

/**
 * A sign-in code check failed. attemptsLeft is set for a wrong code (0 once none are left).
 */
final class CodeCheckFailed extends RuntimeException
{
    public function __construct(public readonly CodeFailure $reason, public readonly ?int $attemptsLeft = null)
    {
        parent::__construct('Sign-in code check failed: '.$reason->value);
    }
}
