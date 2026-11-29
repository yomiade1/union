<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Models\User;
use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\Member;
use Modules\Members\Panels\Union\Resources\MemberResource\Pages\ListMembers;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;

/**
 * Members in the current organisation's tree (UNI-02, view only): name, member ID,
 * branch, status, confirmed date and next check. No staff or phone numbers. Rows
 * come from OrgScope (the tenant's tree), so a branch admin sees their branch only.
 * Needs members.members.view at the tenant. Not tenant-scoped by Filament and not
 * globally searchable (ADR-023).
 */
final class MemberResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'members.union.members';

    public const string PERMISSION = 'members.members.view';

    public const int PER_PAGE = 25;

    public const string DATE_FORMAT = 'j M Y';

    protected static ?string $model = Member::class;

    protected static bool $isScopedToTenant = false;

    protected static bool $isGloballySearchable = false;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'members/people';

    protected static ?string $recordRouteKeyName = 'ulid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('members.union.members.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('members.union.nav.members');
    }

    public static function getNavigationLabel(): string
    {
        return __('members.union.nav.members');
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Organisation && OrgAccess::allows($user, self::PERMISSION, $tenant);
    }

    public static function canView(Model $record): bool
    {
        return false;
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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user:id,name', 'organisation:id,name']))
            ->defaultSort('created_at', 'desc')
            ->paginated([self::PER_PAGE])
            ->defaultPaginationPageOption(self::PER_PAGE)
            ->columns([
                TextColumn::make('user.name')->label(__('members.union.members.columns.name'))
                    ->placeholder('—')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'user',
                        fn (Builder $users): Builder => $users->whereLike('name', '%'.$search.'%'),
                    )),
                TextColumn::make('member_no')->label(__('members.union.members.columns.member_no'))
                    ->fontFamily(FontFamily::Mono)->placeholder('—'),
                TextColumn::make('organisation.name')->label(__('members.union.members.columns.branch'))->wrap(),
                TextColumn::make('status')->label(__('members.union.members.columns.status'))->badge()
                    ->formatStateUsing(fn (MemberStatus $state): string => self::statusLabel($state))
                    ->color(fn (MemberStatus $state): string => self::statusColour($state)),
                TextColumn::make('verified_at')->label(__('members.union.members.columns.confirmed'))
                    ->date(self::DATE_FORMAT, SubmitStaffNumber::TIMEZONE)->placeholder('—')->sortable(),
                TextColumn::make('recheck_due_at')->label(__('members.union.members.columns.recheck'))
                    ->date(self::DATE_FORMAT, SubmitStaffNumber::TIMEZONE)->placeholder('—')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('members.union.members.columns.status'))->native()
                    ->options(self::statusOptions()),
                SelectFilter::make('branch')->label(__('members.union.members.columns.branch'))->native()
                    ->options(fn (): array => self::branchOptions())
                    ->visible(fn (): bool => self::branchOptions() !== [])
                    ->query(fn (Builder $query, array $data): Builder => is_numeric($data['value'] ?? null)
                        ? $query->where('organisation_id', (int) $data['value'])
                        : $query),
            ])
            // Native selects above the table that apply at once (ADR-023), as on Approvals.
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordUrl(null)
            ->emptyStateHeading(__('members.union.members.empty'));
    }

    public static function statusLabel(MemberStatus $status): string
    {
        return __('members.status.'.$status->value);
    }

    public static function statusColour(MemberStatus $status): string
    {
        return match ($status) {
            MemberStatus::Verified, MemberStatus::Retired => 'success',
            MemberStatus::Pending => 'warning',
            MemberStatus::Rejected => 'danger',
            MemberStatus::Lapsed => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        $options = [];
        foreach (MemberStatus::cases() as $status) {
            $options[$status->value] = self::statusLabel($status);
        }

        return $options;
    }

    /**
     * Branches in the tenant's tree, by name (none for a branch tenant).
     *
     * @return array<int, string>
     */
    private static function branchOptions(): array
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Organisation ? ApprovalResource::branchesOf($tenant) : [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
        ];
    }
}
