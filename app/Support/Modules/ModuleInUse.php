<?php

declare(strict_types=1);

namespace App\Support\Modules;

use RuntimeException;

final class ModuleInUse extends RuntimeException
{
    /**
     * @param  list<string>  $dependents
     */
    public static function requiredBy(string $name, array $dependents): self
    {
        return new self("Module [{$name}] cannot be disabled: it is required by ".implode(', ', $dependents).'.');
    }

    public static function alwaysOn(string $name): self
    {
        return new self("Module [{$name}] cannot be disabled.");
    }
}
