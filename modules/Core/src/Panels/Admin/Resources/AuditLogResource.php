<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Resources;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Panels\Admin\Resources\AuditLogResource\Pages\ListAuditEntries;
use Modules\Core\Panels\Admin\Resources\AuditLogResource\Pages\ViewAuditEntry;
use Modules\Identity\Models\User;

/**
 * The audit log, read only (core.audit.view). There are no create, edit or delete pages.
 */
final class AuditLogResource extends Resource
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'core.admin.audit';

    protected static ?string $model = AuditEntry::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'audit-log';

    protected static ?string $recordRouteKeyName = 'ulid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('core.panels.audit.entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('core.panels.audit.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('core.panels.audit.title');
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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('actor'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('core.panels.audit.when'))->dateTime(),
                TextColumn::make('action')->label(__('core.panels.audit.action'))->searchable(),
                TextColumn::make('actor.name')->label(__('core.panels.audit.actor'))
                    ->default(fn (AuditEntry $record): string => $record->actor_label),
                TextColumn::make('subject_type')->label(__('core.panels.audit.subject'))
                    ->formatStateUsing(fn (AuditEntry $record): string => trim(($record->subject_type ?? '').' '.($record->subject_id ?? ''))),
            ])
            ->filters([
                SelectFilter::make('action')->label(__('core.panels.audit.action'))->native()
                    ->options(fn (): array => AuditEntry::query()->distinct()->orderBy('action')->pluck('action', 'action')->all()),
                SelectFilter::make('actor_id')->label(__('core.panels.audit.actor'))->native()
                    ->options(fn (): array => User::query()->whereIn('id', AuditEntry::query()->whereNotNull('actor_id')->distinct()->select('actor_id'))
                        ->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('subject_type')->label(__('core.panels.audit.subject'))->native()
                    ->options(fn (): array => AuditEntry::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type', 'subject_type')->all()),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('from')->label(__('core.panels.audit.from'))->native(),
                        DatePicker::make('until')->label(__('core.panels.audit.until'))->native(),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(is_string($data['from'] ?? null) && $data['from'] !== '', fn (Builder $q): Builder => $q->where('created_at', '>=', $data['from']))
                        ->when(is_string($data['until'] ?? null) && $data['until'] !== '', fn (Builder $q): Builder => $q->where('created_at', '<', now()->parse((string) $data['until'])->addDay()))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextEntry::make('created_at')->label(__('core.panels.audit.when'))->dateTime(),
                TextEntry::make('action')->label(__('core.panels.audit.action')),
                TextEntry::make('actor_label')->label(__('core.panels.audit.actor'))
                    ->formatStateUsing(fn (AuditEntry $record): string => $record->actor->name ?? $record->actor_label),
                TextEntry::make('subject_type')->label(__('core.panels.audit.subject'))
                    ->formatStateUsing(fn (AuditEntry $record): string => trim(($record->subject_type ?? '').' '.($record->subject_id ?? ''))),
                TextEntry::make('ip')->label(__('core.panels.audit.ip'))->placeholder('—'),
                TextEntry::make('hash')->label(__('core.panels.audit.hash'))->fontFamily('mono')->limit(16),
            ]),
            Section::make(__('core.panels.audit.changes'))->schema([
                ViewEntry::make('before')->hiddenLabel()->view('core::panels.audit-diff')
                    ->viewData(fn (AuditEntry $record): array => ['rows' => self::diffRows($record), 'details' => self::encode($record->meta, true)]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditEntries::route('/'),
            'view' => ViewAuditEntry::route('/{record}'),
        ];
    }

    /**
     * One row per changed field: name, value before and value after (as JSON, or a dash when absent).
     *
     * @return list<array{field: string, before: string, after: string}>
     */
    public static function diffRows(AuditEntry $entry): array
    {
        $rows = [];
        foreach (array_unique([...array_keys($entry->before), ...array_keys($entry->after)]) as $field) {
            $rows[] = [
                'field' => (string) $field,
                'before' => array_key_exists($field, $entry->before) ? self::encode($entry->before[$field]) : '—',
                'after' => array_key_exists($field, $entry->after) ? self::encode($entry->after[$field]) : '—',
            ];
        }

        return $rows;
    }

    private static function encode(mixed $value, bool $pretty = false): string
    {
        if ($value === []) {
            return '';
        }

        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | ($pretty ? JSON_PRETTY_PRINT : 0));
    }

    private static function allowed(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('core.audit.view');
    }
}
