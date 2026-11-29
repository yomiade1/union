<?php

declare(strict_types=1);

namespace Tests\Fixtures\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;

/**
 * Settings at union, council and branch level, for the organisation cascade
 * tests (M2 S2.08). No real setting allows an organisation level until M3.
 */
final class OrgSettingsSchema implements SettingsSchema
{
    public static function definitions(): array
    {
        return [
            SettingDefinition::make('demo.limit')->type(SettingType::Integer)->default(5)
                ->rules(['min:1', 'max:30'])->scopes(['platform', 'union', 'council', 'branch'])->lockable()
                ->group('demo.limits')->label('demo.limit')->permission('core.settings.manage'),
            SettingDefinition::make('demo.council_only')->type(SettingType::Integer)->default(2)
                ->scopes(['council'])->group('demo.limits')->label('demo.council_only')->permission('core.settings.manage'),
            SettingDefinition::make('demo.platform_only')->type(SettingType::Integer)->default(1)
                ->permission('core.settings.manage'),
        ];
    }
}
