<?php

declare(strict_types=1);

namespace Modules\Core\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;

/**
 * Core and brand settings (docs/CONFIGURATION.md §4 and §14). All platform scope.
 * The brand defaults are neutral placeholders: the installer asks for the real name.
 */
final class Schema implements SettingsSchema
{
    private const array LOCALES = ['en', 'pcm', 'ha', 'yo', 'ig'];

    public static function definitions(): array
    {
        return [
            self::core('core.installed_at', 'core.system')->permission('core.system.manage'),
            self::core('core.locales', 'core.general')->type(SettingType::MultiSelect)
                ->options(self::LOCALES)->default(self::LOCALES)->rules(['min:1']),
            self::core('core.default_locale', 'core.general')->type(SettingType::Select)
                ->options(self::LOCALES)->default('en'),
            // Null: the admin panel is served on the same host, at /admin.
            self::core('core.hosts.admin', 'core.system')->rules(['max:253'])->permission('core.system.manage'),
            self::core('core.announcement.enabled', 'core.announcement')->type(SettingType::Boolean)->default(false)->public(),
            self::core('core.announcement.text', 'core.announcement')->type(SettingType::Text)->rules(['max:200'])->public(),
            self::core('core.announcement.level', 'core.announcement')->type(SettingType::Select)
                ->options(['info', 'warning', 'danger'])->default('info')->public(),
            self::core('core.maintenance.secret', 'core.maintenance')->type(SettingType::Secret)->permission('core.system.manage'),
            self::core('core.security.csp_report_only', 'core.security')->type(SettingType::Boolean)->default(false)
                ->permission('core.system.manage'),
            self::core('core.security.admin_ip_allowlist', 'core.security')->type(SettingType::List)->default([])
                ->permission('core.system.manage'),
            self::core('core.errors.digest_enabled', 'core.errors')->type(SettingType::Boolean)->default(true),

            self::brand('brand.name')->default('Platform')->rules(['max:40'])->public(),
            self::brand('brand.short_name')->default('Platform')->rules(['max:12'])->public(),
            // A change applies to new member IDs and codes only.
            self::brand('brand.code')->default('PL')->rules(['regex:/^[A-Z]{2,4}$/'])->public(),
            self::brand('brand.tagline')->rules(['max:80'])->public(),
            self::brand('brand.legal_name')->rules(['max:160']),
            self::brand('brand.address')->type(SettingType::Text)->rules(['max:500'])->public(),
            self::brand('brand.support_email')->type(SettingType::Email)->public(),
            self::brand('brand.support_phone')->type(SettingType::Phone)->public(),
            self::brand('brand.whatsapp_number')->type(SettingType::Phone)->public(),
            self::brand('brand.social')->type(SettingType::KeyValue)->default([])->public(),
            self::brand('brand.logo')->type(SettingType::Media)->public(),
            // Used on dark panels; brand('logo_dark') falls back to brand.logo.
            self::brand('brand.logo_dark')->type(SettingType::Media)->public(),
        ];
    }

    private static function core(string $key, string $group): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group($group)
            ->label(self::label($key))
            ->permission('core.settings.manage');
    }

    private static function brand(string $key): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group('brand')
            ->label(self::label($key))
            ->permission('core.brand.manage');
    }

    private static function label(string $key): string
    {
        return 'core.settings.'.str_replace('.', '_', $key);
    }
}
