<?php

declare(strict_types=1);

namespace App\Support\Settings;

use RuntimeException;

final class SettingLocked extends RuntimeException
{
    public static function byAncestor(string $key, string $scopeType): self
    {
        return new self("The setting [{$key}] is locked at the [{$scopeType}] level.");
    }
}
