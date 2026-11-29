<?php

declare(strict_types=1);

namespace App\Support\Phone;

use InvalidArgumentException;

/**
 * The input is not a phone number libphonenumber calls valid. The message never holds the input.
 */
final class InvalidPhoneNumber extends InvalidArgumentException
{
    public static function make(): self
    {
        return new self('That is not a valid phone number.');
    }
}
