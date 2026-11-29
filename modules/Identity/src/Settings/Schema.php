<?php

declare(strict_types=1);

namespace Modules\Identity\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;

/**
 * Staff sign-in and invitation settings (docs/SECURITY.md §1–2). Platform scope only.
 */
final class Schema implements SettingsSchema
{
    public static function definitions(): array
    {
        return [
            self::make('identity.invitation.valid_hours')->default(72)->rules(['min:1', 'max:336']),
            self::make('identity.signin.max_failures')->default(5)->rules(['min:3', 'max:20']),
            self::make('identity.signin.lock_minutes')->default(15)->rules(['min:1', 'max:1440']),
            self::make('identity.reauth.minutes')->default(10)->rules(['min:1', 'max:60']),
        ];
    }

    private static function make(string $key): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->type(SettingType::Integer)
            ->group('identity.security')
            ->label('identity.settings.'.str_replace('.', '_', $key))
            ->permission('core.system.manage');
    }
}
