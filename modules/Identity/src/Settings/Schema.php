<?php

declare(strict_types=1);

namespace Modules\Identity\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;

/**
 * Sign-in, sign-in code, app PIN and invitation settings (docs/SECURITY.md §1–2). Platform scope only.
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
            // Member devices (MEM-11, ADR-026).
            self::make('identity.member.trusted_days')->default(90)->rules(['min:1', 'max:365'])
                ->help('identity.settings.help.member_trusted_days'),
            self::make('identity.device.seen_every_minutes')->default(5)->rules(['min:1', 'max:60']),
            // App PIN (MEM-11): a convenience lock, not a replacement for the code.
            self::pin('identity.app_pin_enabled')->type(SettingType::Boolean)->default(true)
                ->help('identity.settings.help.app_pin_enabled'),
            self::pin('identity.app_pin.max_attempts')->default(5)->rules(['min:3', 'max:10']),
            self::pin('identity.app_pin.lock_minutes')->default(15)->rules(['min:1', 'max:1440']),
            self::pin('identity.app_pin.idle_minutes')->default(15)->rules(['min:1', 'max:1440'])
                ->help('identity.settings.help.app_pin_idle_minutes'),
            // Member sign-in codes (MEM-01).
            self::code('identity.code_length')->default(6)->rules(['min:4', 'max:8']),
            self::code('identity.code_ttl_minutes')->default(10)->rules(['min:1', 'max:60']),
            self::code('identity.code_max_attempts')->default(5)->rules(['min:3', 'max:10']),
            self::code('identity.code_resend_seconds')->default(60)->rules(['min:30', 'max:600']),
            self::code('identity.code.daily_cap_per_phone')->default(10)->rules(['min:1', 'max:50']),
            self::code('identity.code.per_ip_per_hour')->default(20)->rules(['min:1', 'max:1000']),
            self::code('identity.code.per_ip_range_per_day')->default(100)->rules(['min:1', 'max:10000'])
                ->help('identity.settings.help.code_per_ip_range_per_day'),
            self::code('identity.code.checks_per_ip_per_minute')->default(10)->rules(['min:1', 'max:100']),
            self::code('identity.code.allowed_regions')->type(SettingType::List)->default(['NG'])
                ->itemRules(['regex:/^[A-Z]{2}$/'])->help('identity.settings.help.code_allowed_regions'),
            // Email confirmation codes (S4.06, partner sign-up): codes one person may be sent in 24 hours.
            self::code('identity.email_code.daily_cap')->default(10)->rules(['min:1', 'max:50']),
            self::code('identity.code.whatsapp_enabled')->type(SettingType::Boolean)->default(false)
                ->help('identity.settings.help.code_whatsapp_enabled'),
        ];
    }

    private static function pin(string $key): SettingDefinition
    {
        return self::make($key)->group('identity.app_pin');
    }

    private static function code(string $key): SettingDefinition
    {
        return self::make($key)->group('identity.codes');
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
