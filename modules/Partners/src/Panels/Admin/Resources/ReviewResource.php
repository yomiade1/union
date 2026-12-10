<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources;

use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\AssignReview;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages\ListReviews;
use Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages\ReviewPartner;
use Modules\Partners\Reviews\ReviewAssigner;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use UnitEnum;

/**
 * Admin → Partners → Reviews (S5.03, PTR-07, PARTNERS §5 Stage 5): the open
 * review rounds sorted by due time, with reviewer, flags and an SLA badge;
 * filters above the table (native selects); "Take the next one" and Assign.
 * Needs partners.applications.review; Assign also partners.reviews.assign.
 * The search by business name never goes into the address bar. No global
 * search (ADR-023). Registered before PartnerResource.
 */
final class ReviewResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.reviews';

    /** Flags that call for a second approver (ADR-046); the high-risk filter. */
    public const array HIGH_RISK_FLAGS = [PartnerFlag::DuplicateCac, PartnerFlag::RestrictedWords, PartnerFlag::CacCorrected, PartnerFlag::ChecksNotFound];

    protected static ?string $model = PartnerReview::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'partners/reviews';

    protected static ?string $recordRouteKeyName = 'ulid';

    /** No global search: its results box is not CSP-safe (ADR-023). */
    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('partners.admin.reviews.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('partners.admin.reviews.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.admin.reviews.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('partners.nav.partners');
    }

    /**
     * Open rounds that are overdue or due by the end of today in Lagos.
     */
    public static function getNavigationBadge(): ?string
    {
        $count = PartnerReview::query()->withoutGlobalScopes()->where('status', ReviewStatus::Open)
            ->where('sla_due_at', '<=', CarbonImmutable::now(PublishAgreement::TIMEZONE)->endOfDay())
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);
        $allowed = in_array($action, ['viewAny', 'view'], true) && PartnerResource::may(ReviewAssigner::REVIEW);

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * @return Builder<PartnerReview>
     */
    public static function getEloquentQuery(): Builder
    {
        return PartnerReview::query()->withoutGlobalScopes()
            ->where('partner_reviews.status', ReviewStatus::Open)
            ->with(['partner.type', 'reviewer']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('sla_due_at')->orderBy('partner_reviews.id'))
            ->paginated([25])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('business')->label(__('partners.admin.reviews.columns.business'))->weight('semibold')->wrap()
                    ->state(fn (PartnerReview $record): string => $record->partner->trading_name ?? '')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'partner', fn (Builder $p): Builder => $p->withoutGlobalScopes()->whereLike('trading_name', '%'.$search.'%'),
                    )),
                TextColumn::make('type')->label(__('partners.admin.reviews.columns.type'))
                    ->state(fn (PartnerReview $record): string => $record->partner?->type?->label() ?? ''),
                TextColumn::make('state')->label(__('partners.admin.reviews.columns.state'))
                    ->state(fn (PartnerReview $record): string => NigerianStates::name($record->partner->state ?? '')),
                TextColumn::make('round')->label(__('partners.admin.reviews.columns.round')),
                TextColumn::make('reviewer_name')->label(__('partners.admin.reviews.columns.reviewer'))
                    ->state(fn (PartnerReview $record): string => $record->reviewer->name ?? __('partners.admin.reviews.not_assigned')),
                TextColumn::make('flags')->label(__('partners.admin.reviews.columns.flags'))
                    ->state(fn (PartnerReview $record): string => self::flagsText($record))
                    ->tooltip(fn (PartnerReview $record): ?string => self::flagsTooltip($record)),
                TextColumn::make('sla_due_at')->label(__('partners.admin.reviews.columns.due'))->badge()
                    ->formatStateUsing(fn (PartnerReview $record): string => self::dueText($record->sla_due_at))
                    ->color(fn (PartnerReview $record): string => $record->sla_due_at->isPast() ? 'danger' : 'gray'),
                TextColumn::make('sent')->label(__('partners.admin.reviews.columns.sent'))
                    ->state(fn (PartnerReview $record): string => PartnerResource::date($record->partner?->submitted_at)),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('partners.admin.reviews.columns.type'))->native()
                    ->options(fn (): array => app(Terms::class)->options('partner_type'))
                    ->query(fn (Builder $query, array $data): Builder => self::onPartner($query, $data, fn (Builder $p, string $value): Builder => $p
                        ->where('type_term_id', app(Terms::class)->find('partner_type', $value)->id ?? 0))),
                SelectFilter::make('state')->label(__('partners.admin.reviews.columns.state'))->native()
                    ->options(NigerianStates::options())
                    ->query(fn (Builder $query, array $data): Builder => self::onPartner($query, $data, fn (Builder $p, string $value): Builder => $p->where('state', $value))),
                SelectFilter::make('reviewer')->label(__('partners.admin.reviews.filters.reviewer'))->native()
                    ->options(fn (): array => ['me' => __('partners.admin.reviews.filters.me'), 'nobody' => __('partners.admin.reviews.filters.nobody'), ...self::reviewerOptions()])
                    ->query(fn (Builder $query, array $data): Builder => match ($value = is_string($data['value'] ?? null) ? $data['value'] : '') {
                        '' => $query,
                        'me' => $query->where('reviewer_id', auth()->id()),
                        'nobody' => $query->whereNull('reviewer_id'),
                        default => $query->where('reviewer_id', User::query()->where('ulid', $value)->value('id') ?? 0),
                    }),
                SelectFilter::make('flags')->label(__('partners.admin.reviews.filters.flags'))->native()
                    ->options(['high_risk' => __('partners.admin.reviews.filters.high_risk')])
                    ->query(fn (Builder $query, array $data): Builder => ($data['value'] ?? null) === 'high_risk'
                        ? $query->whereHas('partner', fn (Builder $p): Builder => $p->withoutGlobalScopes()->whereRaw(
                            "exists (select 1 from jsonb_array_elements(partners.flags) f where f->>'flag' = any(?::text[]))",
                            ['{'.implode(',', array_map(fn (PartnerFlag $f): string => $f->value, self::HIGH_RISK_FLAGS)).'}'],
                        ))
                        : $query),
                SelectFilter::make('overdue')->label(__('partners.admin.reviews.filters.overdue'))->native()
                    ->options(['1' => __('partners.admin.reviews.filters.overdue_only')])
                    ->query(fn (Builder $query, array $data): Builder => ($data['value'] ?? null) === '1'
                        ? $query->where('sla_due_at', '<', CarbonImmutable::now())
                        : $query),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordUrl(fn (PartnerReview $record): string => self::getUrl('review', ['record' => $record]))
            ->recordActions([
                Action::make('assign')
                    ->label(__('partners.admin.reviews.assign'))
                    ->visible(fn (): bool => PartnerResource::may(AssignReview::PERMISSION))
                    ->schema([
                        Select::make('reviewer')->label(__('partners.admin.reviews.assign_to'))->native()->required()
                            ->options(fn (): array => self::reviewerOptions()),
                    ])
                    ->action(function (PartnerReview $record, array $data): void {
                        $reviewer = User::query()->where('ulid', is_string($data['reviewer'] ?? null) ? $data['reviewer'] : '')->first();
                        try {
                            abort_if($reviewer === null, 404);
                            app(AssignReview::class)->handle(PartnerResource::actor(), $record, $reviewer);
                        } catch (ValidationException $e) {
                            throw PartnerResource::onForm($e, 'mountedActions.0.data.');
                        }
                        Notification::make()->success()->title(__('partners.admin.reviews.assigned', [
                            'name' => $reviewer->name, 'business' => $record->partner->trading_name ?? '',
                        ]))->send();
                    }),
            ])
            ->emptyStateHeading(__('partners.admin.reviews.empty'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReviews::route('/'),
            'review' => ReviewPartner::route('/{record}'),
        ];
    }

    /**
     * "Due in 3 hours" or "Overdue by 1 day".
     */
    public static function dueText(CarbonInterface $due): string
    {
        $now = CarbonImmutable::now();
        $span = $due->diffForHumans($now, CarbonInterface::DIFF_ABSOLUTE, false, 1);

        return $due->lessThan($now)
            ? __('partners.admin.reviews.overdue_by', ['time' => $span])
            : __('partners.admin.reviews.due_in', ['time' => $span]);
    }

    /**
     * Active staff who review partners: user ulid => name.
     *
     * @return array<string, string>
     */
    public static function reviewerOptions(): array
    {
        try {
            return User::permission(ReviewAssigner::REVIEW)->where('type', UserType::Staff)->where('status', UserStatus::Active)
                ->orderBy('name')->pluck('name', 'ulid')->map(fn (mixed $name): string => is_string($name) ? $name : '')->all();
        } catch (PermissionDoesNotExist) {
            return [];
        }
    }

    /**
     * @param  Builder<PartnerReview>  $query
     * @param  array<string, mixed>  $data
     * @param  Closure(Builder<\Modules\Partners\Models\Partner>, string): Builder<\Modules\Partners\Models\Partner>  $where
     * @return Builder<PartnerReview>
     */
    private static function onPartner(Builder $query, array $data, Closure $where): Builder
    {
        $value = is_string($data['value'] ?? null) ? $data['value'] : '';

        return $value === '' ? $query : $query->whereHas('partner', fn (Builder $p): Builder => $where($p->withoutGlobalScopes(), $value));
    }

    private static function flagsText(PartnerReview $record): string
    {
        $count = count($record->partner->flags ?? []);

        return $count === 0 ? __('partners.admin.reviews.no_flags') : (string) $count;
    }

    private static function flagsTooltip(PartnerReview $record): ?string
    {
        $labels = [];
        foreach ($record->partner->flags ?? [] as $item) {
            $labels[] = PartnerFlag::tryFrom($item['flag'])?->label() ?? $item['flag'];
        }

        return $labels === [] ? null : implode(', ', array_unique($labels));
    }
}
