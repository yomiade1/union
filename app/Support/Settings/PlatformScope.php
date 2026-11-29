<?php

declare(strict_types=1);

namespace App\Support\Settings;

/**
 * The top of every scope chain.
 */
final readonly class PlatformScope implements SettingScope
{
    public function settingScopeType(): string
    {
        return self::PLATFORM;
    }

    public function settingScopeId(): ?int
    {
        return null;
    }

    public function settingParent(): ?SettingScope
    {
        return null;
    }
}
