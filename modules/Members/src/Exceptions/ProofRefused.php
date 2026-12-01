<?php

declare(strict_types=1);

namespace Modules\Members\Exceptions;

use RuntimeException;

/**
 * A proof of membership or a decision that cannot go ahead. `reason` is one of
 * the constants; the message is the reason too (never personal data).
 */
final class ProofRefused extends RuntimeException
{
    public const string TOO_MANY_TRIES = 'too_many_tries';

    public const string UNION_NOT_OPEN = 'union_not_open';

    public const string ALREADY_CONFIRMED = 'already_confirmed';

    public const string STAFF_NO_IN_USE = 'staff_no_in_use';

    public const string PAYSLIP_OFF = 'payslip_off';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
