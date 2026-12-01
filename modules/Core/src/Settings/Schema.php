<?php

declare(strict_types=1);

namespace Modules\Core\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;
use Modules\Core\Theme\Rules\MinContrast;
use Modules\Core\Theme\ThemeCss;

/**
 * Core, brand and theme settings (docs/CONFIGURATION.md §4 and §14). All platform scope.
 * The brand defaults are neutral placeholders: the installer asks for the real name.
 */
final class Schema implements SettingsSchema
{
    public const array LOCALES = ['en', 'pcm', 'ha', 'yo', 'ig'];

    public static function definitions(): array
    {
        return [
            self::core('core.installed_at', 'core.system')->permission('core.system.manage'),
            // Set by the installer when the owner skipped the test email; System → Health warns until it is cleared.
            self::core('core.mail.test_skipped', 'core.system')->type(SettingType::Boolean)->default(false)
                ->permission('core.system.manage'),
            self::core('core.locales', 'core.general')->type(SettingType::MultiSelect)
                ->options(self::LOCALES)->default(self::LOCALES)->rules(['min:1']),
            self::core('core.default_locale', 'core.general')->type(SettingType::Select)
                ->options(self::LOCALES)->default('en'),
            // Null: the admin panel is served on the same host, at /admin.
            self::core('core.hosts.admin', 'core.system')->rules(['max:253'])->permission('core.system.manage'),
            // Null: the union portal is served on the same host, at /union.
            self::core('core.hosts.union', 'core.system')->rules(['max:253'])->permission('core.system.manage'),
            // Null: the partner portal is served on the same host, at /partner (S4.04).
            self::core('core.hosts.partner', 'core.system')->rules(['max:253'])->permission('core.system.manage'),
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
            // System → Health warns when the database passes 80% of this size.
            self::core('core.health.db_size_warn_gb', 'core.health')->type(SettingType::Integer)->default(50)
                ->rules(['min:1', 'max:100000'])->permission('core.system.manage'),
            // Public forms (Honeypot, the public-form limiter): the least time a person takes, and posts per address an hour.
            self::core('core.forms.min_fill_seconds', 'core.forms')->type(SettingType::Integer)->default(3)
                ->rules(['min:0', 'max:60'])->permission('core.system.manage'),
            self::core('core.forms.per_ip_per_hour', 'core.forms')->type(SettingType::Integer)->default(5)
                ->rules(['min:1', 'max:1000'])->permission('core.system.manage'),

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

            // DESIGN.md §2: the three colours owners pick; the rest are worked out by ThemeCss.
            self::theme('theme.primary')->type(SettingType::Colour)->default(ThemeCss::DEFAULTS['theme.primary'])
                ->rules([new MinContrast(4.5, ThemeCss::ON_CANDIDATES)]),
            self::theme('theme.link')->type(SettingType::Colour)->default(ThemeCss::DEFAULTS['theme.link'])
                ->rules([new MinContrast(4.5, '#FFFFFF'), new MinContrast(4.5, '#F5F2EA')]),
            self::theme('theme.accent')->type(SettingType::Colour)->default(ThemeCss::DEFAULTS['theme.accent'])
                ->rules([new MinContrast(4.5, ThemeCss::ON_CANDIDATES)]),
            self::theme('theme.radius')->type(SettingType::Integer)->default(ThemeCss::DEFAULTS['theme.radius'])->rules(['between:6,16']),
            self::theme('theme.font')->type(SettingType::Select)->options(['system', 'inter'])->default(ThemeCss::DEFAULTS['theme.font']),
            self::theme('theme.default_mode')->type(SettingType::Select)->options(['auto', 'light', 'dark'])
                ->default(ThemeCss::DEFAULTS['theme.default_mode']),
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

    private static function theme(string $key): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group('theme')
            ->label(self::label($key))
            ->permission('core.theme.manage')
            ->public();
    }

    private static function label(string $key): string
    {
        return 'core.settings.'.str_replace('.', '_', $key);
    }
}
