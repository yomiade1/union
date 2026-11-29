<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages;

use App\Support\Modules\ModuleRegistry;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsRegistry;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Panels\Admin\Pages\Concerns\EditsSettings;
use Modules\Identity\Models\User;

/**
 * One settings page per enabled module that declares settings (admin/settings/{module}),
 * built from its definitions. Needs core.settings.view; each field can be saved only
 * with its definition's permission. The brand and theme groups have their own pages.
 */
final class SettingsPage extends Page
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.settings';

    /** Setting groups edited on their own pages (BrandPage, ThemePage). */
    private const array OWN_PAGES = ['brand', 'theme'];

    use EditsSettings {
        mount as protected mountSettings;
    }

    public string $module = '';

    protected static ?string $slug = 'settings/{module}';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    public function mount(string $module): void
    {
        abort_unless(in_array($module, self::modulesWithSettings(), true), 404);
        $this->module = $module;

        $this->mountSettings();
    }

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'settings';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.settings.view');
    }

    public function getTitle(): string
    {
        return __('core.panels.settings.title', ['module' => self::moduleLabel($this->module)]);
    }

    public static function getNavigationGroup(): string
    {
        return __('core.panels.nav.settings');
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $items = [];
        foreach (self::modulesWithSettings() as $index => $module) {
            $items[] = NavigationItem::make(__('core.panels.settings.nav', ['module' => self::moduleLabel($module)]))
                ->key(self::class.'.'.$module)
                ->group(self::getNavigationGroup())
                ->icon(self::$navigationIcon)
                ->sort(20 + $index)
                ->activeWhen(fn (): bool => request()->routeIs(self::getRouteName()) && request()->route('module') === $module)
                ->url(self::getUrl(['module' => $module]));
        }

        return $items;
    }

    /**
     * Module keys (lowercase) of enabled modules with settings outside the brand and theme groups.
     *
     * @return list<string>
     */
    public static function modulesWithSettings(): array
    {
        $registry = app(SettingsRegistry::class);
        $modules = app(ModuleRegistry::class);

        $keys = [];
        foreach ($registry->all() as $key => $definition) {
            $owner = $registry->owner($key);
            if (! in_array($definition->group, self::OWN_PAGES, true) && $modules->isEnabled($owner)) {
                $keys[strtolower($owner)] = true;
            }
        }

        return array_keys($keys);
    }

    /**
     * @return list<SettingDefinition>
     */
    protected function settingDefinitions(): array
    {
        $registry = app(SettingsRegistry::class);

        return array_values(array_filter(
            $registry->all(),
            fn (SettingDefinition $definition): bool => ! in_array($definition->group, self::OWN_PAGES, true)
                && strtolower($registry->owner($definition->key)) === $this->module,
        ));
    }

    private static function moduleLabel(string $module): string
    {
        $key = $module.'.module.label';

        return trans()->has($key) ? (string) __($key) : ucfirst($module);
    }
}
