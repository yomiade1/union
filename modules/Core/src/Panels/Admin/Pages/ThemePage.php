<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsRegistry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Panels\Admin\Pages\Concerns\EditsSettings;
use Modules\Core\Panels\SettingsFormBuilder;
use Modules\Core\Theme\Colour;
use Modules\Core\Theme\Contrast;
use Modules\Core\Theme\ThemeCss;
use Modules\Identity\Models\User;

/**
 * Appearance → Theme (DESIGN.md §2, CONFIGURATION.md §4): the theme.* settings with a
 * live preview in light and dark, and the contrast of each colour in words.
 */
final class ThemePage extends Page
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.theme';

    use EditsSettings;

    protected static ?string $slug = 'theme';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static ?int $navigationSort = 11;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.theme.manage');
    }

    public function getTitle(): string
    {
        return __('core.panels.theme.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.theme.nav');
    }

    public static function getNavigationGroup(): string
    {
        return __('core.panels.nav.settings');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 2])->schema([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')->label(__('core.panels.settings.save'))->submit('save')->keyBindings(['mod+s']),
                        ]),
                    ]),
                View::make('core::panels.theme-preview')->viewData(fn (): array => $this->preview()),
            ]),
        ]);
    }

    /**
     * Tokens and contrast for the values in the form (unsaved), for the preview.
     *
     * @return array{light: string, dark: string, ratios: list<array{label: string, other: string, ratio: float, needs: float, pass: bool}>, font: bool}
     */
    public function preview(): array
    {
        $values = [];
        foreach (array_keys(ThemeCss::DEFAULTS) as $key) {
            $state = $this->data[SettingsFormBuilder::fieldName($key)] ?? null;
            $values[$key] = $state ?? ThemeCss::DEFAULTS[$key];
        }
        foreach (['theme.primary', 'theme.link', 'theme.accent'] as $key) {
            $values[$key] = is_string($values[$key]) && Colour::isHex($values[$key]) ? strtoupper($values[$key]) : ThemeCss::DEFAULTS[$key];
        }
        $radius = $values['theme.radius'];
        $values['theme.radius'] = is_numeric($radius) && (int) $radius >= 6 && (int) $radius <= 16 ? (int) $radius : ThemeCss::DEFAULTS['theme.radius'];

        $tokens = ThemeCss::tokens($values);
        $primary = (string) $values['theme.primary'];
        $link = (string) $values['theme.link'];
        $accent = (string) $values['theme.accent'];
        $ratios = [
            $this->ratio('primary', $primary, Contrast::best($primary, ThemeCss::ON_CANDIDATES)),
            $this->ratio('link_surface', $link, '#FFFFFF'),
            $this->ratio('link_bg', $link, '#F5F2EA'),
            $this->ratio('accent', $accent, Contrast::best($accent, ThemeCss::ON_CANDIDATES)),
        ];

        return [
            'light' => self::style($tokens['light']),
            'dark' => self::style($tokens['dark']),
            'ratios' => $ratios,
            'font' => $values['theme.font'] === 'inter',
        ];
    }

    /**
     * @return list<SettingDefinition>
     */
    protected function settingDefinitions(): array
    {
        return array_values(array_filter(
            app(SettingsRegistry::class)->all(),
            fn (SettingDefinition $definition): bool => $definition->group === 'theme',
        ));
    }

    /**
     * @return array{label: string, other: string, ratio: float, needs: float, pass: bool}
     */
    private function ratio(string $pair, string $colour, string $other): array
    {
        $ratio = Contrast::ratio($colour, $other);

        return ['label' => (string) __('core.panels.theme.pairs.'.$pair), 'other' => $other, 'ratio' => $ratio, 'needs' => 4.5, 'pass' => $ratio >= 4.5];
    }

    /**
     * CSS variables for the preview's style attribute (validated hex and rem values only).
     *
     * @param  array<string, string>  $tokens
     */
    private static function style(array $tokens): string
    {
        $out = '';
        foreach ($tokens as $name => $value) {
            if (str_starts_with($name, '--color-') || str_starts_with($name, '--radius')) {
                $out .= $name.':'.$value.';';
            }
        }

        return $out;
    }
}
