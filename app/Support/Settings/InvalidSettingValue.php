<?php

declare(strict_types=1);

namespace App\Support\Settings;

use RuntimeException;

final class InvalidSettingValue extends RuntimeException
{
    /**
     * @param  list<string>  $messages  the validator's messages
     */
    public function __construct(public readonly string $key, public readonly array $messages)
    {
        parent::__construct("Invalid value for the setting [{$key}]: ".implode(' ', $messages));
    }
}
