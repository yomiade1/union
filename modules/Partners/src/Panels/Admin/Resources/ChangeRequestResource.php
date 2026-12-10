<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Partners\Actions\DecideChangeRequest;
use Modules\Partners\Enums\ChangeRequestStatus;
use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Panels\Admin\Resources\ChangeRequestResource\Pages\ListChangeRequests;
use Modules\Partners\Panels\Admin\Resources\ChangeRequestResource\Pages\ViewChangeRequest;
use Modules\Partners\Support\TaxNumber;
use UnitEnum;

/**
 * Admin → Partners → Change requests (S5.07, PARTNERS §11, ADR-047): changes
 * live partners asked for that wait for staff, newest first, pending by
 * default. Needs partners.changes.review. No global search (ADR-023).
 * Registered before PartnerResource.
 */
final class ChangeRequestResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.changes';

    protected static ?string $model = ChangeRequest::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'partners/changes';

    protected static ?string $recordRouteKeyName = 'ulid';

    /** No global search: its results box is not CSP-safe (ADR-023). */
    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?int $navigationSort = 6;

    public static function getModelLabel(): string
    {
        return __('partners.admin.changes.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('partners.admin.changes.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.admin.changes.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('partners.nav.partners');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = ChangeRequest::query()->withoutGlobalScopes()->where('status', ChangeRequestStatus::Pending->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);
        $allowed = in_array($action, ['viewAny', 'view'], true) && PartnerResource::may(DecideChangeRequest::PERMISSION);

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * @return Builder<ChangeRequest>
     */
    public static function getEloquentQuery(): Builder
    {
        return ChangeRequest::query()->withoutGlobalScopes()->with(['partner', 'requester']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->paginated([25])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('business')->label(__('partners.admin.changes.columns.business'))->weight('semibold')->wrap()
                    ->state(fn (ChangeRequest $record): string => $record->partner->trading_name ?? ''),
                TextColumn::make('what')->label(__('partners.admin.changes.columns.what'))->wrap()
                    ->state(fn (ChangeRequest $record): string => implode(', ', DecideChangeRequest::labels($record))),
                TextColumn::make('asked_by')->label(__('partners.admin.changes.columns.asked_by'))
                    ->state(fn (ChangeRequest $record): string => $record->requester->name ?? ''),
                TextColumn::make('created_at')->label(__('partners.admin.changes.columns.when'))
                    ->formatStateUsing(fn (ChangeRequest $record): string => PartnerResource::date($record->created_at)),
                TextColumn::make('status')->label(__('partners.admin.changes.columns.status'))->badge()
                    ->formatStateUsing(fn (ChangeRequest $record): string => $record->status->label())
                    ->color(fn (ChangeRequest $record): string => self::colour($record->status)),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('partners.admin.changes.columns.status'))->native()
                    ->options(collect(ChangeRequestStatus::cases())->mapWithKeys(fn (ChangeRequestStatus $s): array => [$s->value => $s->label()])->all())
                    ->default(ChangeRequestStatus::Pending->value),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordUrl(fn (ChangeRequest $record): string => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__('partners.admin.changes.empty'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListChangeRequests::route('/'),
            'view' => ViewChangeRequest::route('/{record}'),
        ];
    }

    /**
     * A value as the view page shows it: the tax number masked, an empty value as "(none)".
     */
    public static function shown(string $field, ?string $value): string
    {
        if ($value === null || $value === '') {
            return __('partners.changes.cleared');
        }

        return $field === 'tax_number' ? TaxNumber::mask($value) : $value;
    }

    public static function colour(ChangeRequestStatus $status): string
    {
        return match ($status) {
            ChangeRequestStatus::Pending => 'warning',
            ChangeRequestStatus::Approved => 'success',
            ChangeRequestStatus::Declined => 'danger',
            ChangeRequestStatus::Withdrawn => 'gray',
        };
    }
}
