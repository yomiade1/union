<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages;

use App\Support\Modules\ModuleInUse;
use App\Support\Modules\ModuleManifest;
use App\Support\Modules\ModuleRegistry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Modules\Identity\Models\User;

/**
 * Lists modules with their version, state and dependencies, and turns them on
 * or off (core.modules.manage). Required modules cannot be turned off here.
 */
final class ModulesPage extends Page implements HasTable
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.modules';

    use InteractsWithTable;

    protected static ?string $slug = 'modules';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static ?int $navigationSort = 40;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.modules.manage');
    }

    public function getTitle(): string
    {
        return __('core.panels.modules.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.modules.nav');
    }

    public static function getNavigationGroup(): string
    {
        return __('core.panels.nav.system');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->rows())
            ->columns([
                TextColumn::make('label')->label(__('core.panels.modules.name')),
                TextColumn::make('version')->label(__('core.panels.modules.version')),
                IconColumn::make('enabled')->label(__('core.panels.modules.enabled'))->boolean(),
                TextColumn::make('requires')->label(__('core.panels.modules.requires')),
            ])
            ->recordActions([
                Action::make('disable')
                    ->label(__('core.panels.modules.disable'))
                    ->color('danger')
                    ->visible(fn (array $record): bool => $record['enabled'] && $record['can_disable'])
                    ->requiresConfirmation()
                    ->modalDescription(__('core.panels.modules.disable_effects'))
                    ->action(fn (array $record) => $this->toggle($record['name'], false)),
                Action::make('enable')
                    ->label(__('core.panels.modules.enable'))
                    ->visible(fn (array $record): bool => ! $record['enabled'])
                    ->requiresConfirmation()
                    ->modalDescription(__('core.panels.modules.enable_effects'))
                    ->action(fn (array $record) => $this->toggle($record['name'], true)),
            ]);
    }

    public function toggle(string $name, bool $enable): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->can('core.modules.manage'), 403);

        $registry = app(ModuleRegistry::class);
        try {
            $enable ? $registry->enable($name, $user) : $registry->disable($name, $user);
        } catch (ModuleInUse $e) {
            Notification::make()->danger()->title(__('core.panels.modules.cannot_disable'))->body($e->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($enable ? __('core.panels.modules.enabled_done') : __('core.panels.modules.disabled_done'))->send();
    }

    /**
     * @return array<string, array{name: string, label: string, version: string, enabled: bool, can_disable: bool, requires: string}>
     */
    private function rows(): array
    {
        $registry = app(ModuleRegistry::class);
        $registry->refresh();

        $rows = [];
        foreach ($registry->all() as $manifest) {
            /** @var ModuleManifest $manifest */
            $rows[$manifest->name] = [
                'name' => $manifest->name,
                'label' => trans()->has($manifest->label) ? (string) __($manifest->label) : $manifest->name,
                'version' => $manifest->version,
                'enabled' => $registry->isEnabled($manifest->name),
                'can_disable' => $manifest->canDisable,
                'requires' => $manifest->requires === [] ? '—' : implode(', ', $manifest->requires),
            ];
        }

        return $rows;
    }
}
