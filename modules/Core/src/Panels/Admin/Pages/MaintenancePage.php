<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsRegistry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Modules\Core\Actions\ToggleMaintenance;
use Modules\Core\Panels\Admin\Pages\Concerns\EditsSettings;
use Modules\Identity\Models\User;

/**
 * Maintenance mode and the announcement banner (core.maintenance.manage). Turning
 * maintenance on gives this browser the bypass cookie, so the operator keeps access.
 */
final class MaintenancePage extends Page
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.maintenance';

    use EditsSettings;

    protected static ?string $slug = 'maintenance';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?int $navigationSort = 60;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.maintenance.manage');
    }

    public function getTitle(): string
    {
        return __('core.panels.maintenance.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.maintenance.nav');
    }

    public static function getNavigationGroup(): string
    {
        return __('core.panels.nav.system');
    }

    public function content(Schema $schema): Schema
    {
        $active = app(ToggleMaintenance::class)->isActive();
        $secret = setting('core.maintenance.secret');

        return $schema->components([
            Section::make(__('core.panels.maintenance.status_heading'))
                ->schema([
                    Text::make($active ? __('core.panels.maintenance.on') : __('core.panels.maintenance.off')),
                    Text::make(__('core.panels.maintenance.bypass', ['url' => url('/'.(is_string($secret) ? $secret : ''))]))
                        ->visible($active && is_string($secret)),
                ])
                ->footer([
                    Actions::make([
                        Action::make('enableMaintenance')
                            ->label(__('core.panels.maintenance.enable'))
                            ->color('danger')
                            ->visible(! $active)
                            ->requiresConfirmation()
                            ->modalDescription(__('core.panels.maintenance.enable_effects'))
                            ->action(fn () => $this->enableMaintenance()),
                        Action::make('disableMaintenance')
                            ->label(__('core.panels.maintenance.disable'))
                            ->visible($active)
                            ->requiresConfirmation()
                            ->action(fn () => $this->disableMaintenance()),
                    ]),
                ]),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('core.panels.settings.save'))->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function enableMaintenance(): void
    {
        $secret = app(ToggleMaintenance::class)->enable($this->settingsUser());

        // The bypass cookie is not encrypted (bootstrap/app.php), as the maintenance check runs before cookies are decrypted.
        cookie()->queue(MaintenanceModeBypassCookie::create($secret));

        Notification::make()->warning()->title(__('core.panels.maintenance.enabled_done'))->send();
        $this->redirect(self::getUrl());
    }

    public function disableMaintenance(): void
    {
        app(ToggleMaintenance::class)->disable($this->settingsUser());

        Notification::make()->success()->title(__('core.panels.maintenance.disabled_done'))->send();
        $this->redirect(self::getUrl());
    }

    /**
     * @return list<SettingDefinition>
     */
    protected function settingDefinitions(): array
    {
        return array_values(array_filter(
            app(SettingsRegistry::class)->all(),
            fn (SettingDefinition $definition): bool => $definition->group === 'core.announcement',
        ));
    }
}
