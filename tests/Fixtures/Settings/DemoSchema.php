<?php

declare(strict_types=1);

namespace Tests\Fixtures\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;

/**
 * Settings of the Demo fixture module: one setting for each scope rule the tests need.
 */
final class DemoSchema implements SettingsSchema
{
    public static function definitions(): array
    {
        return [
            SettingDefinition::make('demo.limit')->type(SettingType::Integer)->default(5)
                ->rules(['min:1', 'max:30'])->scopes(['platform', 'union', 'branch'])->lockable()
                ->permission('demo.settings.manage'),
            SettingDefinition::make('demo.platform_only')->type(SettingType::Integer)->default(1)
                ->permission('demo.settings.manage'),
            SettingDefinition::make('demo.api_token')->type(SettingType::Secret)
                ->permission('demo.settings.manage'),
        ];
    }
}
