<?php

declare(strict_types=1);

namespace App\Support\Settings;

/**
 * A level a setting can be set at: platform, union, council or branch
 * (docs/CONFIGURATION.md §3). Organisations implement it from M2.
 */
interface SettingScope
{
    public const string PLATFORM = 'platform';

    public const array TYPES = ['platform', 'union', 'council', 'branch'];

    public function settingScopeType(): string;

    public function settingScopeId(): ?int;

    /**
     * The next level up, or null at the platform.
     */
    public function settingParent(): ?SettingScope;
}
