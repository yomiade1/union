<?php

declare(strict_types=1);

namespace App\Support\Settings;

use InvalidArgumentException;

final class UnknownSetting extends InvalidArgumentException
{
    public static function key(string $key): self
    {
        return new self("No module declares the setting [{$key}].");
    }
}
