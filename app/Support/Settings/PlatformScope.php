<?php

declare(strict_types=1);

namespace App\Support\Settings;

/**
 * The top of every scope chain.
 */
final readonly class PlatformScope implements LabelledScope, SettingScope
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

    public function settingScopeLabel(): string
    {
        return (string) __('core.settings.levels.platform');
    }
}
