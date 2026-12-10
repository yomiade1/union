<?php

declare(strict_types=1);

namespace Modules\Offers\Panels\Admin\Resources;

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
use Modules\Core\Taxonomy\Terms;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Models\Offer;
use Modules\Offers\Panels\Admin\Resources\OfferResource\Pages\ListOffers;
use Modules\Offers\Panels\Admin\Resources\OfferResource\Pages\ViewOffer;
use Modules\Offers\Panels\Partner\Resources\OfferResource as PartnerOfferResource;
use Modules\Offers\Policies\OfferPolicy;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Support\WorkingDays;
use UnitEnum;

/**
 * Admin → Deals → Deals (S5.14, PTR-05): every deal, in review first by sent
 * time, with partner, type, status, sent and due (offers.review_sla_days
 * working days); filters status, type and category. Needs offers.offers.view;
 * deciding needs offers.offers.review. No global search (ADR-023).
 */
final class OfferResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'offers.admin.offers';

    protected static ?string $model = Offer::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'offers';

    protected static ?string $recordRouteKeyName = 'ulid';

    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('offers.portal.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('offers.admin.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('offers.admin.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('offers.nav.offers');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Offer::query()->withoutGlobalScopes()->where('status', OfferStatus::InReview->value)->whereNull('deleted_at')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);

        return in_array($action, ['viewAny', 'view'], true) && PartnerResource::may(OfferPolicy::STAFF_VIEW) ? Response::allow() : Response::deny();
    }

    /**
     * @return Builder<Offer>
     */
    public static function getEloquentQuery(): Builder
    {
        return Offer::query()->withoutGlobalScopes()->whereNull('offers.deleted_at')->with('partner');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw("case when offers.status = 'in_review' then 0 else 1 end")
                ->orderBy('offers.sent_at')->orderByDesc('offers.id'))
            ->paginated([25])
            ->columns([
                TextColumn::make('business')->label(__('offers.admin.columns.partner'))->weight('semibold')
                    ->state(fn (Offer $record): string => $record->partner->trading_name ?? ''),
                TextColumn::make('title')->label(__('offers.portal.columns.title'))->wrap()->state(fn (Offer $record): string => $record->title()),
                TextColumn::make('type')->label(__('offers.portal.columns.type'))->formatStateUsing(fn (Offer $record): string => $record->type->label()),
                TextColumn::make('status')->label(__('offers.portal.columns.status'))->badge()
                    ->formatStateUsing(fn (Offer $record): string => $record->status->label())
                    ->color(fn (Offer $record): string => PartnerOfferResource::colour($record->status)),
                TextColumn::make('sent_at')->label(__('offers.admin.columns.sent'))->formatStateUsing(fn (Offer $record): string => PartnerResource::date($record->sent_at)),
                TextColumn::make('due')->label(__('offers.admin.columns.due'))
                    ->state(fn (Offer $record): string => $record->status === OfferStatus::InReview && $record->sent_at !== null
                        ? PartnerResource::date(self::due($record)) : ''),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('offers.portal.columns.status'))->native()
                    ->options(collect(OfferStatus::cases())->mapWithKeys(fn (OfferStatus $s): array => [$s->value => $s->label()])->all())
                    ->default(OfferStatus::InReview->value)
                    ->query(fn (Builder $q, array $data): Builder => is_string($data['value'] ?? null) && $data['value'] !== '' ? $q->where('offers.status', $data['value']) : $q),
                SelectFilter::make('type')->label(__('offers.portal.columns.type'))->native()
                    ->options(collect(OfferType::cases())->mapWithKeys(fn (OfferType $t): array => [$t->value => $t->label()])->all())
                    ->query(fn (Builder $q, array $data): Builder => is_string($data['value'] ?? null) && $data['value'] !== '' ? $q->where('offers.type', $data['value']) : $q),
                SelectFilter::make('category')->label(__('offers.builder.fields.category'))->native()
                    ->options(fn (): array => app(Terms::class)->options('offer_category'))
                    ->query(fn (Builder $q, array $data): Builder => is_string($data['value'] ?? null) && $data['value'] !== ''
                        ? $q->where('offers.category_term_id', app(Terms::class)->find('offer_category', $data['value'])->id ?? 0) : $q),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordUrl(fn (Offer $record): string => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__('offers.admin.empty'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOffers::route('/'),
            'view' => ViewOffer::route('/{record}'),
        ];
    }

    public static function due(Offer $offer): ?\Carbon\CarbonImmutable
    {
        $days = setting('offers.review_sla_days');

        return $offer->sent_at === null ? null : WorkingDays::add($offer->sent_at, is_int($days) ? $days : 1);
    }
}
