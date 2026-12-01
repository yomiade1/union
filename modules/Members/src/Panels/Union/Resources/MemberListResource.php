<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Models\User;
use Modules\Members\Enums\ListProblem;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Models\MemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\ListMemberLists;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\MapMemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\UploadMemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\ViewMemberList;
use Modules\Members\Policies\MemberListPolicy;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;

/**
 * Member lists in the union portal (UNI-03): the lists of the current
 * organisation's tree (OrgScope), newest first; upload and map pages. Needs
 * members.lists.manage at the current organisation. Not tenant-scoped by
 * Filament (OrgScope limits rows) and not globally searchable (ADR-023).
 */
final class MemberListResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'members.union.lists';

    protected static ?string $model = MemberList::class;

    protected static bool $isScopedToTenant = false;

    protected static bool $isGloballySearchable = false;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'members/lists';

    protected static ?string $recordRouteKeyName = 'ulid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('members.lists.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('members.union.nav.lists');
    }

    public static function getNavigationLabel(): string
    {
        return __('members.union.nav.lists');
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

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('uploader:id,name'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('file_name')->label(__('members.lists.file_name')),
                TextColumn::make('uploader.name')->label(__('members.lists.uploaded_by'))->placeholder('—'),
                TextColumn::make('created_at')->label(__('members.lists.uploaded_at'))->dateTime('j M Y, g:ia'),
                TextColumn::make('row_count')->label(__('members.lists.rows'))->numeric(),
                TextColumn::make('status')->label(__('members.lists.status_label'))->badge()
                    ->color(fn (MemberListStatus $state): string => $state->colour())
                    ->formatStateUsing(fn (MemberListStatus $state): string => $state->label()),
            ])
            ->recordUrl(fn (MemberList $record): ?string => $record->status === MemberListStatus::Uploaded
                ? null
                : ViewMemberList::getUrl(['record' => $record]))
            ->recordActions([
                Action::make('map')->label(__('members.lists.map_action'))
                    ->visible(fn (MemberList $record): bool => $record->status === MemberListStatus::Uploaded)
                    ->url(fn (MemberList $record): string => MapMemberList::getUrl(['record' => $record])),
            ])
            ->emptyStateHeading(__('members.lists.empty'));
    }

    /**
     * The list report (S3.05): counts, why it failed, who has joined, problem rows.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('members.lists.report'))->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('status')->label(__('members.lists.status_label'))->badge()
                    ->color(fn (MemberListStatus $state): string => $state->colour())
                    ->formatStateUsing(fn (MemberListStatus $state): string => $state->label()),
                TextEntry::make('uploader.name')->label(__('members.lists.uploaded_by'))->placeholder('—'),
                TextEntry::make('created_at')->label(__('members.lists.uploaded_at'))->dateTime('j M Y, g:ia'),
                TextEntry::make('row_count')->label(__('members.lists.rows_read'))->numeric(),
                TextEntry::make('valid_count')->label(__('members.lists.rows_ready'))->numeric(),
                TextEntry::make('error_count')->label(__('members.lists.problem_count'))->numeric(),
                TextEntry::make('failure')->label(__('members.lists.failure_label'))->columnSpanFull()
                    ->visible(fn (MemberList $record): bool => $record->status === MemberListStatus::Failed && $record->failure !== null)
                    ->formatStateUsing(fn (ListProblem $state): string => $state->failureMessage(self::maxRows())),
                TextEntry::make('effective_at')->label(__('members.lists.effective_at'))->dateTime('j M Y, g:ia')
                    ->visible(fn (MemberList $record): bool => $record->status === MemberListStatus::Active),
                TextEntry::make('matched')->label(__('members.lists.matched_label'))->columnSpan(['default' => 1, 'md' => 2])
                    ->visible(fn (MemberList $record): bool => $record->status === MemberListStatus::Active)
                    ->placeholder(__('members.lists.matched_pending'))
                    ->formatStateUsing(fn (MemberList $record): string => __('members.lists.matched', [
                        'matched' => number_format((int) $record->matched),
                        'rows' => number_format($record->valid_count),
                    ])),
            ]),
            View::make('members::panels.union.list-report')
                ->visible(fn (MemberList $record): bool => $record->status !== MemberListStatus::Failed)
                ->viewData(fn (MemberList $record): array => [
                    'total' => $record->error_count,
                    'problems' => array_map(fn (array $error): array => [
                        'row' => $error['row'],
                        'label' => ListProblem::tryFrom($error['problem'])?->label() ?? '',
                    ], $record->errors),
                ]),
        ]);
    }

    private static function maxRows(): int
    {
        $max = setting('members.lists.max_rows');

        return is_int($max) ? $max : 0;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMemberLists::route('/'),
            'upload' => UploadMemberList::route('/upload'),
            'view' => ViewMemberList::route('/{record}'),
            'map' => MapMemberList::route('/{record}/map'),
        ];
    }

    public static function mayManage(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Organisation && OrgAccess::allows($user, MemberListPolicy::MANAGE, $tenant);
    }

    public static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
