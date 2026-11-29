<?php

declare(strict_types=1);

namespace Modules\Messaging\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;

/**
 * Text message settings (docs/INTEGRATIONS.md §4, ADR-025). Platform scope only.
 */
final class Schema implements SettingsSchema
{
    public const array DRIVERS = ['fake', 'termii'];

    /** A sender ID Termii accepts: 3 to 11 letters, numbers or spaces. */
    public const string SENDER_ID_PATTERN = '/^[A-Za-z0-9 ]{3,11}$/';

    public static function definitions(): array
    {
        return [
            self::make('messaging.sms.driver')->type(SettingType::Select)->options(self::DRIVERS)->default('fake'),
            self::make('messaging.sms.sender_id')->type(SettingType::String)->rules(['regex:'.self::SENDER_ID_PATTERN])
                ->help('messaging.settings.help.sender_id'),
            self::make('messaging.sms.termii.base_url')->type(SettingType::Url)->default('https://api.ng.termii.com')
                ->help('messaging.settings.help.termii_base_url'),
            self::make('messaging.sms.termii.api_key')->type(SettingType::Secret),
            self::make('messaging.sms.termii.secret_key')->type(SettingType::Secret)
                ->help('messaging.settings.help.termii_secret_key'),
            self::make('messaging.sms.timeout_seconds')->type(SettingType::Integer)->default(5)->rules(['min:1', 'max:30']),
            self::make('messaging.sms.daily_cap')->type(SettingType::Integer)->default(2000)->rules(['min:1', 'max:1000000'])
                ->help('messaging.settings.help.daily_cap'),
            self::make('messaging.sms.test_skipped')->type(SettingType::Boolean)->default(false)
                ->help('messaging.settings.help.test_skipped'),
        ];
    }

    private static function make(string $key): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group('messaging.sms')
            ->label('messaging.settings.'.str_replace('.', '_', $key))
            ->permission('core.system.manage');
    }
}
