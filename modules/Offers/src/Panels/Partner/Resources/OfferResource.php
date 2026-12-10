<?php

declare(strict_types=1);

namespace Modules\Offers\Panels\Partner\Resources;

use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Offers\Actions\DuplicateOffer;
use Modules\Offers\Actions\EndOffer;
use Modules\Offers\Actions\PauseOffer;
use Modules\Offers\Actions\ResumeOffer;
use Modules\Offers\Contracts\RedemptionStats;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Models\Offer;
use Modules\Offers\Panels\Partner\Resources\OfferResource\Pages\BuildOffer;
use Modules\Offers\Panels\Partner\Resources\OfferResource\Pages\CreateOffer;
use Modules\Offers\Panels\Partner\Resources\OfferResource\Pages\ListOffers;
use Modules\Offers\Policies\OfferPolicy;
use Modules\Offers\Rules\OfferLimits;
use Modules\Partners\Models\Partner;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Support\PartnerAccess;
use Throwable;
use UnitEnum;

/**
 * Deals in the partner portal (S5.12, PTR-05): the list with status, dates,
 * uses this month and budget used, filtered by status; "Create a deal" from a
 * template; the builder; pause, resume, end and duplicate. Needs
 * offers.deals.manage at the tenant; records of the tenant only.
 */
final class OfferResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'offers.portal.deals';

    protected static ?string $model = Offer::class;

    protected static bool $isScopedToTenant = false;

    protected static bool $isGloballySearchable = false;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'deals';

    protected static ?string $recordRouteKeyName = 'ulid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('offers.portal.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('offers.portal.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('offers.portal.title');
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);
        $allowed = match ($action) {
            'viewAny', 'create' => self::mayManage(),
            'view', 'update' => self::mayManage() && $record instanceof Offer && $record->partner_id === self::tenant()->id,
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * @return Builder<Offer>
     */
    public static function getEloquentQuery(): Builder
    {
        $tenant = Filament::getTenant();

        return Offer::query()->where('offers.partner_id', $tenant instanceof Partner ? $tenant->id : 0);
    }

    public static function table(Table $table): Table
    {
        $stats = app(RedemptionStats::class);

        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('offers.updated_at')->orderByDesc('offers.id'))
            ->paginated([25])
            ->columns([
                TextColumn::make('title')->label(__('offers.portal.columns.title'))->weight('semibold')->wrap()
                    ->state(fn (Offer $record): string => $record->title()),
                TextColumn::make('type')->label(__('offers.portal.columns.type'))
                    ->formatStateUsing(fn (Offer $record): string => $record->type->label()),
                TextColumn::make('status')->label(__('offers.portal.columns.status'))->badge()
                    ->formatStateUsing(fn (Offer $record): string => $record->status->label())
                    ->color(fn (Offer $record): string => self::colour($record->status)),
                TextColumn::make('dates')->label(__('offers.portal.columns.dates'))
                    ->state(fn (Offer $record): string => self::dates($record)),
                TextColumn::make('uses')->label(__('offers.portal.columns.uses'))
                    ->state(fn (Offer $record): string => (string) $stats->uses($record, now()->startOfMonth()->toImmutable())),
                TextColumn::make('budget')->label(__('offers.portal.columns.budget'))
                    ->state(fn (Offer $record): string => self::budgetUsed($record, $stats)),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('offers.portal.columns.status'))->native()
                    ->options(collect(OfferStatus::cases())->mapWithKeys(fn (OfferStatus $s): array => [$s->value => $s->label()])->all())
                    ->query(fn (Builder $query, array $data): Builder => is_string($data['value'] ?? null) && $data['value'] !== ''
                        ? $query->where('offers.status', $data['value']) : $query),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordUrl(fn (Offer $record): ?string => $record->isEditable() ? self::getUrl('build', ['record' => $record]) : null)
            ->recordActions([
                Action::make('pause')->label(__('offers.portal.pause'))->color('gray')
                    ->visible(fn (Offer $record): bool => $record->status === OfferStatus::Live)
                    ->requiresConfirmation()->modalHeading(__('offers.portal.pause_heading'))
                    ->action(fn (Offer $record) => self::run(fn () => app(PauseOffer::class)->handle(self::actor(), $record), 'paused')),
                Action::make('resume')->label(__('offers.portal.resume'))
                    ->visible(fn (Offer $record): bool => $record->status === OfferStatus::Paused)
                    ->action(fn (Offer $record) => self::run(fn () => app(ResumeOffer::class)->handle(self::actor(), $record), 'resumed')),
                Action::make('end')->label(__('offers.portal.end'))->color('danger')
                    ->visible(fn (Offer $record): bool => in_array($record->status, [OfferStatus::Live, OfferStatus::Paused, OfferStatus::Scheduled], true))
                    ->requiresConfirmation()->modalHeading(__('offers.portal.end_heading'))->modalSubmitActionLabel(__('offers.portal.end'))
                    ->action(fn (Offer $record) => self::run(fn () => app(EndOffer::class)->handle(self::actor(), $record), 'ended')),
                Action::make('duplicate')->label(__('offers.portal.duplicate'))->color('gray')
                    ->action(function (Offer $record) {
                        $copy = app(DuplicateOffer::class)->handle(self::actor(), $record);
                        Notification::make()->success()->title(__('offers.portal.duplicated'))->send();

                        return redirect(self::getUrl('build', ['record' => $copy]));
                    }),
            ])
            ->emptyStateHeading(__('offers.portal.empty'))
            ->emptyStateActions([
                Action::make('create_first')->label(__('offers.portal.create'))->url(fn (): string => self::getUrl('create')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOffers::route('/'),
            'create' => CreateOffer::route('/create'),
            'build' => BuildOffer::route('/{record}/build'),
        ];
    }

    public static function mayManage(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, OfferPolicy::MANAGE, $tenant);
    }

    public static function tenant(): Partner
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Partner, 404);

        return $tenant;
    }

    public static function actor(): User
    {
        return PartnerResource::actor();
    }

    public static function colour(OfferStatus $status): string
    {
        return match ($status) {
            OfferStatus::Live => 'success',
            OfferStatus::InReview, OfferStatus::Scheduled => 'info',
            OfferStatus::ChangesRequested, OfferStatus::Paused => 'warning',
            OfferStatus::Rejected => 'danger',
            default => 'gray',
        };
    }

    private static function dates(Offer $offer): string
    {
        $from = $offer->starts_at === null ? null : PartnerResource::date($offer->starts_at);
        $to = $offer->ends_at === null ? null : PartnerResource::date($offer->ends_at);

        return match (true) {
            $from !== null && $to !== null => __('offers.portal.from_to', ['from' => $from, 'to' => $to]),
            $to !== null => __('offers.portal.until', ['date' => $to]),
            $from !== null => __('offers.portal.from', ['date' => $from]),
            default => __('offers.portal.no_end'),
        };
    }

    private static function budgetUsed(Offer $offer, RedemptionStats $stats): string
    {
        try {
            $budget = OfferLimits::fromArray($offer->limits)->budgetKobo;
        } catch (Throwable) {
            $budget = null;
        }

        return $budget === null ? '' : intdiv(100 * $stats->discountKobo($offer), $budget).'%';
    }

    /**
     * @param  Closure(): void  $action
     */
    private static function run(Closure $action, string $done): void
    {
        try {
            $action();
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            Notification::make()->danger()->title(__('offers.portal.cannot'))->send();

            return;
        }
        Notification::make()->success()->title(__('offers.portal.'.$done))->send();
    }
}
