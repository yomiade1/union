<?php

declare(strict_types=1);

namespace Modules\Identity\Codes;

use RuntimeException;

/**
 * A sign-in code was not sent. Nothing was stored or sent.
 */
final class CodeRequestRefused extends RuntimeException
{
    public function __construct(public readonly CodeRefusal $reason, public readonly ?int $retryAfter = null)
    {
        parent::__construct('Sign-in code refused: '.$reason->value);
    }
}
