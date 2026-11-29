<?php

declare(strict_types=1);

namespace App\Support\Modules;

use RuntimeException;

final class InvalidManifest extends RuntimeException
{
    public static function badKey(string $path, string $key, string $reason): self
    {
        return new self("Module manifest [{$path}/module.php] has an invalid [{$key}]: {$reason}");
    }

    public static function unreadable(string $path): self
    {
        return new self("Module manifest [{$path}/module.php] must return an array.");
    }

    public static function missingDependency(string $path, string $dependency): self
    {
        return new self("Module manifest [{$path}/module.php] has an invalid [requires]: module [{$dependency}] does not exist.");
    }

    /**
     * @param  list<string>  $chain
     */
    public static function cycle(array $chain): self
    {
        return new self('Module dependency cycle: '.implode(' -> ', $chain).'.');
    }

    public static function duplicate(string $path, string $name): self
    {
        return new self("Module manifest [{$path}/module.php] has an invalid [name]: module [{$name}] is declared twice.");
    }
}
