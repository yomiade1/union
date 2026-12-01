<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Admin\Resources;

use App\Support\Security\Mask;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Models\User;
use Modules\Members\Actions\DecideDataRequest;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Models\DataRequest;
use Modules\Members\Panels\Admin\Resources\DataRequestResource\Pages\ListDataRequests;
use Modules\Members\Panels\Admin\Resources\DataRequestResource\Pages\ViewDataRequest;

/**
 * Every data request with its due date (S3.20, SECURITY §5, THREAT-MODEL T18):
 * oldest due first, overdue ones marked, the member's phone masked. Corrections
 * are answered on the view page; exports and deletions run by themselves and
 * are read-only. Needs members.data_requests.manage (Compliance). Opening the
 * list exports nothing, so it asks for no re-authentication; decisions are audited.
 */
final class DataRequestResource extends Resource
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'members.admin.data_requests';

    protected static ?string $model = DataRequest::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'data-requests';

    protected static ?string $recordRouteKeyName = 'ulid';

    /** No global search: its results box is not CSP-safe (ADR-023). */
    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return __('members.data_requests.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('members.data_requests.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('identity.nav.people');
    }

    public static function canViewAny(): bool
    {
        return self::mayManage();
    }

    public static function canView(Model $record): bool
    {
        return self::mayManage();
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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user:id,phone_e164', 'handler:id,name']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('due_at')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('type')->label(__('members.data_requests.type_label'))
                    ->formatStateUsing(fn (DataRequestType $state): string => $state->label()),
                TextColumn::make('status')->label(__('members.data_requests.status_label'))->badge()
                    ->color(fn (DataRequestStatus $state): string => $state->colour())
                    ->formatStateUsing(fn (DataRequestStatus $state): string => $state->label()),
                TextColumn::make('due_at')->label(__('members.data_requests.due'))->dateTime('j M Y')->sortable(),
                TextColumn::make('overdue')->label('')->badge()->color('danger')
                    ->state(fn (DataRequest $record): ?string => $record->isOverdue() ? (string) __('members.data_requests.overdue') : null),
                TextColumn::make('created_at')->label(__('members.data_requests.received'))->dateTime('j M Y')->sortable(),
                TextColumn::make('member')->label(__('members.data_requests.member'))
                    ->state(fn (DataRequest $record): string => self::maskedPhone($record)),
                TextColumn::make('handler.name')->label(__('members.data_requests.handled_by'))->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('members.data_requests.type_label'))->native()->options(DataRequestType::options()),
                SelectFilter::make('status')->label(__('members.data_requests.status_label'))->native()->options(DataRequestStatus::options()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextEntry::make('type')->label(__('members.data_requests.type_label'))
                    ->formatStateUsing(fn (DataRequestType $state): string => $state->label()),
                TextEntry::make('status')->label(__('members.data_requests.status_label'))->badge()
                    ->color(fn (DataRequestStatus $state): string => $state->colour())
                    ->formatStateUsing(fn (DataRequestStatus $state): string => $state->label()),
                TextEntry::make('member')->label(__('members.data_requests.member'))
                    ->state(fn (DataRequest $record): string => self::maskedPhone($record)),
                TextEntry::make('created_at')->label(__('members.data_requests.received'))->dateTime('j M Y, g:ia'),
                TextEntry::make('due_at')->label(__('members.data_requests.due'))->dateTime('j M Y'),
                TextEntry::make('completed_at')->label(__('members.data_requests.completed_at'))->dateTime('j M Y, g:ia')->placeholder('—'),
                TextEntry::make('handler.name')->label(__('members.data_requests.handled_by'))->placeholder('—'),
                // The member's correction text, decrypted for staff with the permission only.
                TextEntry::make('details')->label(__('members.data_requests.details'))->columnSpanFull()
                    ->state(fn (DataRequest $record): ?string => $record->type === DataRequestType::Correct ? $record->details : null)
                    ->visible(fn (DataRequest $record): bool => $record->type === DataRequestType::Correct),
                TextEntry::make('note')->label(__('members.data_requests.note'))->placeholder('—')->columnSpanFull(),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDataRequests::route('/'),
            'view' => ViewDataRequest::route('/{record}'),
        ];
    }

    public static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public static function maskedPhone(DataRequest $record): string
    {
        $phone = $record->user?->phone_e164;

        return $phone === null ? '—' : Mask::phone($phone);
    }

    private static function mayManage(): bool
    {
        $user = auth()->user();

        // The admin panel runs with no permission team, so can() is the platform check (loaded once per request).
        return $user instanceof User && $user->can(DecideDataRequest::PERMISSION);
    }
}
