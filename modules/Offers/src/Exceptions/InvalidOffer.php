<?php

declare(strict_types=1);

namespace Modules\Offers\Exceptions;

use InvalidArgumentException;

/**
 * A deal rule that cannot be read (S5.11): `field` names the input, `reason` the copy key under offers.invalid.
 */
final class InvalidOffer extends InvalidArgumentException
{
    public function __construct(public readonly string $field, public readonly string $reason)
    {
        parent::__construct("Invalid deal {$field}: {$reason}.");
    }
}
