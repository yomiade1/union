<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Models\User;
use Modules\Members\Actions\DecideMany;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Panels\Union\Resources\ApprovalResource\Pages\ListApprovals;
use Modules\Members\Panels\Union\Resources\ApprovalResource\Pages\ReviewApproval;
use Modules\Members\Support\ReasonLabels;
use Modules\Members\Support\StaffNumber;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;

/**
 * The approvals queue in the union portal (UNI-02): open verifications in the
 * current organisation's tree (OrgScope), oldest first, with masked staff
 * numbers, why each needs a person, and bulk approve or reject. Needs
 * members.approvals.manage at the tenant; every decision checks it again at the
 * row's own organisation. Not tenant-scoped by Filament and not globally
 * searchable (ADR-023).
 */
final class ApprovalResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'members.union.approvals';

    public const string PERMISSION = 'members.approvals.manage';

    public const int PER_PAGE = 25;

    protected static ?string $model = MemberVerification::class;

    protected static bool $isScopedToTenant = false;

    protected static bool $isGloballySearchable = false;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'members/approvals';

    protected static ?string $recordRouteKeyName = 'ulid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckCircle;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('members.approvals.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('members.union.nav.approvals');
    }

    public static function getNavigationLabel(): string
    {
        return __('members.union.nav.approvals');
    }

    /**
     * Open items in the tenant's tree, one count query.
     */
    public static function getNavigationBadge(): ?string
    {
        $count = self::getEloquentQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    /**
     * @return Builder<MemberVerification>
     */
    public static function getEloquentQuery(): Builder
    {
        return MemberVerification::query()->where('result', VerificationResult::Review);
    }

    public static function canViewAny(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Organisation && self::mayDecide($tenant);
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof MemberVerification && $record->organisation !== null && self::mayDecide($record->organisation);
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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['member.user:id,name', 'organisation', 'row']))
            ->defaultSort('created_at', 'asc')
            ->paginated([self::PER_PAGE])
            ->defaultPaginationPageOption(self::PER_PAGE)
            ->columns([
                TextColumn::make('member.user.name')->label(__('members.approvals.columns.name'))
                    ->placeholder('—')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'member.user',
                        fn (Builder $users): Builder => $users->whereLike('name', '%'.$search.'%'),
                    )),
                TextColumn::make('staff_no')->label(__('members.approvals.columns.staff_no'))
                    ->fontFamily(FontFamily::Mono)
                    ->state(fn (MemberVerification $record): string => self::maskedStaffNo($record)),
                TextColumn::make('organisation.name')->label(__('members.approvals.columns.branch'))->wrap(),
                TextColumn::make('method')->label(__('members.approvals.columns.sent'))
                    ->formatStateUsing(fn (VerificationMethod $state): string => self::methodLabel($state)),
                TextColumn::make('reason')->label(__('members.approvals.columns.why'))->badge()
                    ->state(fn (MemberVerification $record): string => ReasonLabels::label($record->reason, $record->row))
                    ->color(fn (MemberVerification $record): string => ReasonLabels::colour($record->reason)),
                TextColumn::make('created_at')->label(__('members.approvals.columns.waiting'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('branch')->label(__('members.approvals.columns.branch'))->native()
                    ->options(fn (): array => self::branchOptions())
                    ->visible(fn (): bool => self::branchOptions() !== [])
                    ->query(fn (Builder $query, array $data): Builder => is_numeric($data['value'] ?? null)
                        ? $query->where('organisation_id', (int) $data['value'])
                        : $query),
                SelectFilter::make('reason')->label(__('members.approvals.columns.why'))->native()
                    ->options(ReasonLabels::options()),
            ])
            // Native selects above the table that apply at once, as the prototype's toolbar (ADR-023).
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordUrl(fn (MemberVerification $record): string => ReviewApproval::getUrl(['record' => $record]))
            ->recordActions([
                Action::make('review')->label(__('members.approvals.review'))->button()->outlined()->size('sm')
                    ->url(fn (MemberVerification $record): string => ReviewApproval::getUrl(['record' => $record])),
            ])
            ->toolbarActions([
                BulkAction::make('approve')->label(__('members.approvals.approve_selected'))
                    ->icon(Heroicon::OutlinedCheck)->color('primary')
                    ->requiresConfirmation()
                    ->modalIcon(null)
                    ->modalHeading(fn (Collection $records): string => trans_choice('members.approvals.approve_confirm', $records->count(), ['count' => $records->count()]))
                    ->modalDescription(null)
                    ->modalSubmitActionLabel(__('members.approvals.approve'))
                    ->modalCancelActionLabel(__('members.approvals.keep_waiting'))
                    ->action(fn (Collection $records) => self::decideMany($records, null))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('reject')->label(__('members.approvals.reject_selected'))
                    ->color('gray')
                    ->modalHeading(fn (Collection $records): string => trans_choice('members.approvals.reject_heading', $records->count(), ['count' => $records->count()]))
                    ->modalDescription(__('members.approvals.reject_body'))
                    ->schema(self::rejectFields())
                    ->modalSubmitActionLabel(fn (Collection $records): string => trans_choice('members.approvals.reject_button', $records->count(), ['count' => $records->count()]))
                    ->modalCancelActionLabel(__('members.approvals.keep_waiting'))
                    ->color('danger')
                    ->action(function (Collection $records, array $data): void {
                        self::decideMany($records, $data);
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading(__('members.approvals.empty'));
    }

    /**
     * The reason (four union reasons, native select) and an optional note.
     *
     * @return list<Select|Textarea>
     */
    public static function rejectFields(): array
    {
        $reasons = [];
        foreach (DecideMany::UNION_REASONS as $reason) {
            $reasons[$reason->value] = __('members.approvals.reject_reasons.'.$reason->value);
        }

        return [
            Select::make('reason')->label(__('members.approvals.reason'))->native()->required()->options($reasons),
            self::noteField(),
        ];
    }

    public static function noteField(): Textarea
    {
        return Textarea::make('note')->label(__('members.approvals.note'))->maxLength(500)->rows(3);
    }

    /**
     * @param  Collection<array-key, Model>  $records
     * @param  array<string, mixed>|null  $reject  the reject form (null approves)
     */
    private static function decideMany(Collection $records, ?array $reject): void
    {
        if ($records->count() > DecideMany::MAX) {
            Notification::make()->danger()->title(__('members.approvals.too_many', ['max' => DecideMany::MAX]))->send();

            return;
        }

        $verifications = $records->filter(fn (Model $record): bool => $record instanceof MemberVerification)->values();
        $decide = app(DecideMany::class);
        $result = $reject === null
            ? $decide->approve(self::actor(), $verifications)
            : $decide->reject(self::actor(), $verifications, RejectReason::from((string) $reject['reason']), self::note($reject['note'] ?? null));

        if ($result['done'] > 0) {
            Notification::make()->success()
                ->title(trans_choice($reject === null ? 'members.approvals.approved' : 'members.approvals.rejected', $result['done'], ['count' => $result['done']]))
                ->send();
        }
        if ($result['skipped'] > 0) {
            Notification::make()->warning()
                ->title(trans_choice('members.approvals.skipped', $result['skipped'], ['count' => $result['skipped']]))
                ->send();
        }
    }

    public static function note(mixed $note): ?string
    {
        return is_string($note) && trim($note) !== '' ? $note : null;
    }

    public static function maskedStaffNo(MemberVerification $record): string
    {
        $staffNo = $record->member?->staff_no;

        return is_string($staffNo) && $staffNo !== '' ? StaffNumber::mask($staffNo) : '—';
    }

    public static function methodLabel(VerificationMethod $method): string
    {
        return __('members.approvals.method.'.$method->value);
    }

    /**
     * Branches in the tenant's tree, by name (asked once per request: the filter reads it several times).
     *
     * @return array<int, string>
     */
    private static function branchOptions(): array
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Organisation ? self::branchesOf($tenant) : [];
    }

    /**
     * @return array<int, string>
     */
    private static function branchesOf(Organisation $tenant): array
    {
        return once(function () use ($tenant): array {
            /** @var array<int, string> */
            return Organisation::query()->withoutGlobalScopes()->withinTree($tenant)
                ->where('type', OrganisationType::Branch)->orderBy('name')->pluck('name', 'id')->all();
        });
    }

    public static function mayDecide(Organisation $organisation): bool
    {
        $user = auth()->user();

        return $user instanceof User && OrgAccess::allows($user, self::PERMISSION, $organisation);
    }

    public static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApprovals::route('/'),
            'review' => ReviewApproval::route('/{record}'),
        ];
    }
}
