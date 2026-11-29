<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Actions\ResolveSystemError;
use Modules\Core\Errors\SystemError;
use Modules\Core\Panels\Admin\Resources\SystemErrorsResource\Pages\ListSystemErrors;
use Modules\Core\Panels\Admin\Resources\SystemErrorsResource\Pages\ViewSystemError;
use Modules\Identity\Models\User;

/**
 * Error groups (core.health.view): list, view, mark resolved. Nothing else is editable.
 */
final class SystemErrorsResource extends Resource
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.errors';

    protected static ?string $model = SystemError::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'system-errors';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBugAnt;

    protected static ?int $navigationSort = 25;

    public static function getModelLabel(): string
    {
        return __('core.panels.errors.entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('core.panels.errors.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.errors.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('core.panels.nav.system');
    }

    public static function canViewAny(): bool
    {
        return self::allowed();
    }

    public static function canView(Model $record): bool
    {
        return self::allowed();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_seen_at', 'desc')
            ->columns([
                TextColumn::make('class')->label(__('core.panels.errors.class'))
                    ->formatStateUsing(fn (string $state): string => class_basename($state))
                    ->description(fn (SystemError $record): string => $record->file.':'.$record->line)->searchable(),
                TextColumn::make('message')->label(__('core.panels.errors.message'))->limit(120)->wrap()->searchable(),
                TextColumn::make('count')->label(__('core.panels.errors.count'))->numeric()->sortable(),
                TextColumn::make('last_seen_at')->label(__('core.panels.errors.last_seen'))->since()->sortable(),
                TextColumn::make('resolved_at')->label(__('core.panels.errors.state'))->badge()
                    ->state(fn (SystemError $record): string => $record->isResolved() ? 'resolved' : 'open')
                    ->formatStateUsing(fn (string $state): string => (string) __('core.panels.errors.states.'.$state))
                    ->color(fn (string $state): string => $state === 'resolved' ? 'success' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('resolved')->label(__('core.panels.errors.resolved_filter'))->native()
                    ->default(false)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('resolved_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('resolved_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ])
            ->recordActions([
                ViewAction::make(),
                self::resolveAction(),
            ]);
    }

    public static function resolveAction(): Action
    {
        return Action::make('resolve')
            ->label(__('core.panels.errors.resolve'))
            ->requiresConfirmation()
            ->modalDescription(__('core.panels.errors.resolve_help'))
            ->visible(fn (SystemError $record): bool => ! $record->isResolved())
            ->action(function (SystemError $record): void {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);
                app(ResolveSystemError::class)->handle($user, $record);
                Notification::make()->success()->title(__('core.panels.errors.resolved'))->send();
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextEntry::make('class')->label(__('core.panels.errors.class')),
                TextEntry::make('file')->label(__('core.panels.errors.where'))
                    ->formatStateUsing(fn (SystemError $record): string => $record->file.':'.$record->line),
                TextEntry::make('message')->label(__('core.panels.errors.message'))->columnSpanFull(),
                TextEntry::make('count')->label(__('core.panels.errors.count')),
                TextEntry::make('first_seen_at')->label(__('core.panels.errors.first_seen'))->dateTime(),
                TextEntry::make('last_seen_at')->label(__('core.panels.errors.last_seen'))->dateTime(),
                TextEntry::make('resolved_at')->label(__('core.panels.errors.resolved_at'))->dateTime()->placeholder('—'),
            ]),
            Section::make(__('core.panels.errors.sample'))->schema([
                TextEntry::make('sample')->hiddenLabel()->fontFamily('mono')
                    ->state(fn (SystemError $record): string => (string) json_encode($record->sample ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSystemErrors::route('/'),
            'view' => ViewSystemError::route('/{record}'),
        ];
    }

    private static function allowed(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.health.view');
    }
}
