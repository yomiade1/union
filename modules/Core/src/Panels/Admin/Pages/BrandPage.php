<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsRegistry;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Panels\Admin\Pages\Concerns\EditsSettings;
use Modules\Identity\Models\User;

/**
 * The brand settings group (docs/CONFIGURATION.md §4). The panel header, page
 * titles and sign-in page read brand('name') on every request, so a saved name
 * shows on the next page load.
 */
final class BrandPage extends Page
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.brand';

    use EditsSettings;

    protected static ?string $slug = 'brand';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.brand.manage');
    }

    public function getTitle(): string
    {
        return __('core.panels.brand.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.brand.nav');
    }

    public static function getNavigationGroup(): string
    {
        return __('core.panels.nav.settings');
    }

    /**
     * @return list<SettingDefinition>
     */
    protected function settingDefinitions(): array
    {
        return array_values(array_filter(
            app(SettingsRegistry::class)->all(),
            fn (SettingDefinition $definition): bool => $definition->group === 'brand',
        ));
    }
}
