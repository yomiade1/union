<?php

declare(strict_types=1);

namespace Modules\Core\Install;

/**
 * Whether setup has finished: `core.installed_at` is set by CompleteInstall.
 *
 * Tests start from an installed app (Tests\TestCase binds assumeInstalled());
 * the installer tests use the real state.
 */
final readonly class InstallState
{
    private function __construct(private ?bool $assumed = null) {}

    public static function fromSettings(): self
    {
        return new self;
    }

    public static function assumeInstalled(): self
    {
        return new self(true);
    }

    public function installed(): bool
    {
        if ($this->assumed !== null) {
            return $this->assumed;
        }

        $at = setting('core.installed_at');

        return is_string($at) && $at !== '';
    }
}
