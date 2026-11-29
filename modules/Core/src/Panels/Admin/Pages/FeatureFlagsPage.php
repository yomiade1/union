<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Modules\Core\Actions\SetFeatureFlag;
use Modules\Core\Flags\FeatureFlags;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;

/**
 * Feature flags that modules define, and the rule for each (core.flags.manage).
 */
final class FeatureFlagsPage extends Page implements HasTable
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.flags';

    use InteractsWithTable;

    protected static ?string $slug = 'feature-flags';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?int $navigationSort = 50;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.flags.manage');
    }

    public function getTitle(): string
    {
        return __('core.panels.flags.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.flags.nav');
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
            ->emptyStateHeading(__('core.panels.flags.empty'))
            ->columns([
                TextColumn::make('label')->label(__('core.panels.flags.flag'))->description(fn (array $record): string => $record['name']),
                TextColumn::make('state')->label(__('core.panels.flags.state')),
            ])
            ->recordActions([
                Action::make('change')
                    ->label(__('core.panels.flags.change'))
                    ->fillForm(fn (array $record): array => ['mode' => $record['mode'], 'users' => $record['users']])
                    ->schema([
                        Select::make('mode')->label(__('core.panels.flags.mode'))->native()->required()->options($this->modeOptions())->live(),
                        CheckboxList::make('users')->label(__('core.panels.flags.users'))->searchable()
                            ->options(fn (): array => User::query()->where('type', UserType::Staff)->orderBy('name')->limit(500)->pluck('name', 'id')->all())
                            ->visible(fn (Get $get): bool => $get('mode') === 'users'),
                    ])
                    ->action(function (array $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        $users = is_array($data['users'] ?? null) ? array_map(intval(...), $data['users']) : [];

                        app(SetFeatureFlag::class)->handle($user, $record['name'], (string) $data['mode'], array_values($users));

                        Notification::make()->success()->title(__('core.panels.flags.saved'))->send();
                    }),
            ]);
    }

    /**
     * @return array<string, string>
     */
    private function modeOptions(): array
    {
        $options = [];
        foreach (FeatureFlags::MODES as $mode) {
            $options[$mode] = (string) __('core.panels.flags.modes.'.$mode);
        }

        return $options;
    }

    /**
     * @return array<string, array{name: string, label: string, state: string, mode: string, users: list<int>}>
     */
    private function rows(): array
    {
        $flags = app(FeatureFlags::class);

        $rows = [];
        foreach ($flags->all() as $name => $flag) {
            $rule = $flags->rule($name);
            $state = match ($rule['mode']) {
                'default' => __('core.panels.flags.states.default', ['state' => $flag['default'] ? __('core.panels.flags.on') : __('core.panels.flags.off')]),
                'users' => trans_choice('core.panels.flags.states.users', count($rule['users']), ['count' => count($rule['users'])]),
                default => __('core.panels.flags.states.'.$rule['mode']),
            };

            $rows[$name] = [
                'name' => $name,
                'label' => trans()->has($flag['label']) ? (string) __($flag['label']) : $name,
                'state' => (string) $state,
                'mode' => $rule['mode'],
                'users' => $rule['users'],
            ];
        }

        return $rows;
    }
}
