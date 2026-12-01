<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources;

use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\CloseLocation;
use Modules\Partners\Actions\SaveLocation;
use Modules\Partners\Data\LocationData;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Locations\HolidayHours;
use Modules\Partners\Locations\InvalidHours;
use Modules\Partners\Locations\OpeningHours;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\CreateLocation;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\EditLocation;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\ImportLocations;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\ListLocations;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\MapLocationImport;
use Modules\Partners\Panels\Partner\Resources\LocationResource\Pages\PreviewLocationImport;
use Modules\Partners\Policies\PartnerLocationPolicy;
use Modules\Partners\Support\PartnerAccess;
use UnitEnum;

/**
 * Locations in the partner portal (S4.19, PTR-04, PARTNERS §8): the current
 * partner's shops with brand, state, address, today's hours and status;
 * filters above the table (native selects), search by name kept out of the
 * address bar; add and edit with where it is, the weekly opening hours (one
 * span a day, native time inputs) and, on edit, holiday hours. Needs
 * partners.locations.manage at the tenant. Not tenant-scoped by Filament
 * (PartnerScope limits rows) and not globally searchable (ADR-023).
 */
final class LocationResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.locations';

    public const int PER_PAGE = 25;

    /** Days "Copy Monday" fills. */
    public const array COPY_TO = ['tue', 'wed', 'thu', 'fri'];

    protected static ?string $model = PartnerLocation::class;

    protected static bool $isScopedToTenant = false;

    protected static bool $isGloballySearchable = false;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'locations';

    protected static ?string $recordRouteKeyName = 'ulid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('partners.locations.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('partners.locations.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.locations.title');
    }

    /**
     * Every page and action asks here: partners.locations.manage at the tenant, and a record of the tenant. The
     * model policy is not used, because its create() needs the partner (PartnerLocationPolicy). Closing is the
     * table's own action (CloseLocation), never Filament's delete.
     */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);
        $allowed = match ($action) {
            'viewAny', 'create' => self::mayManage(),
            'view', 'update' => self::mayManage() && $record instanceof PartnerLocation && $record->partner_id === self::tenant()->id,
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * @return Builder<PartnerLocation>
     */
    public static function getEloquentQuery(): Builder
    {
        $tenant = Filament::getTenant();

        return PartnerLocation::query()->where('partner_id', $tenant instanceof Partner ? $tenant->id : 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('partners.locations.where'))->key('where')->schema([
                TextInput::make('name')->label(__('partners.locations.name'))
                    ->required()->minLength(SaveLocation::NAME_MIN)->maxLength(SaveLocation::NAME_MAX),
                Select::make('brand_id')->label(__('partners.locations.brand'))->native()
                    ->placeholder(__('partners.locations.all_brands'))
                    ->options(fn (): array => self::brandOptions()),
                Textarea::make('address')->label(__('partners.locations.address'))->rows(3)
                    ->required()->minLength(SaveLocation::ADDRESS_MIN)->maxLength(SaveLocation::ADDRESS_MAX),
                Select::make('state')->label(__('partners.locations.state'))->native()->required()
                    ->placeholder(__('partners.locations.choose_state'))
                    ->options(NigerianStates::options()),
                TextInput::make('lga')->label(__('partners.locations.lga'))->maxLength(SaveLocation::LGA_MAX),
                TextInput::make('phone')->label(__('partners.locations.phone'))->tel()->maxLength(20),
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('lat')->label(__('partners.locations.lat'))->inputMode('decimal')->maxLength(12)
                        ->helperText(__('partners.locations.coordinates_hint')),
                    TextInput::make('lng')->label(__('partners.locations.lng'))->inputMode('decimal')->maxLength(12),
                ]),
            ]),
            Section::make(__('partners.locations.hours_title'))->key('opening_hours')
                ->description(__('partners.locations.hours_hint'))
                ->headerActions([
                    Action::make('copyMonday')->label(__('partners.locations.copy_monday'))->color('gray')
                        ->action(function (Get $get, Set $set): void {
                            foreach (self::COPY_TO as $day) {
                                $set("hours.{$day}.closed", (bool) $get('hours.mon.closed'));
                                $set("hours.{$day}.open", $get('hours.mon.open'));
                                $set("hours.{$day}.close", $get('hours.mon.close'));
                            }
                        }),
                ])
                ->schema(array_map(fn (string $day): Fieldset => Fieldset::make(__('partners.locations.days.'.$day))
                    ->columns(['default' => 1, 'sm' => 3])
                    ->schema([
                        Checkbox::make("hours.{$day}.closed")->label(__('partners.locations.closed'))->live(),
                        TimePicker::make("hours.{$day}.open")->label(__('partners.locations.opens'))
                            ->seconds(false)->format('H:i')
                            ->disabled(fn (Get $get): bool => (bool) $get("hours.{$day}.closed")),
                        TimePicker::make("hours.{$day}.close")->label(__('partners.locations.closes'))
                            ->seconds(false)->format('H:i')
                            ->disabled(fn (Get $get): bool => (bool) $get("hours.{$day}.closed")),
                    ]), OpeningHours::DAYS)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('brand:id,name'))
            ->defaultSort('name')
            ->paginated([self::PER_PAGE])
            ->defaultPaginationPageOption(self::PER_PAGE)
            ->columns([
                TextColumn::make('name')->label(__('partners.locations.name'))->weight('semibold')->wrap()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereLike('name', '%'.$search.'%')),
                TextColumn::make('brand.name')->label(__('partners.locations.brand'))
                    ->placeholder(__('partners.locations.all_brands')),
                TextColumn::make('state')->label(__('partners.locations.state'))
                    ->formatStateUsing(fn (string $state): string => NigerianStates::name($state)),
                TextColumn::make('address')->label(__('partners.locations.address'))->wrap(),
                TextColumn::make('today')->label(__('partners.locations.today'))
                    ->state(fn (PartnerLocation $record): string => self::today($record)),
                TextColumn::make('status')->label(__('partners.locations.status'))->badge()
                    ->formatStateUsing(fn (LocationStatus $state): string => $state->label())
                    ->color(fn (LocationStatus $state): string => $state === LocationStatus::Active ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('state')->label(__('partners.locations.state'))->native()
                    ->options(NigerianStates::options()),
                SelectFilter::make('brand')->label(__('partners.locations.brand'))->native()
                    ->options(fn (): array => self::brandOptions())
                    ->query(fn (Builder $query, array $data): Builder => is_numeric($data['value'] ?? null)
                        ? $query->where('brand_id', (int) $data['value'])
                        : $query),
                SelectFilter::make('status')->label(__('partners.locations.status'))->native()
                    ->options(array_combine(
                        array_map(fn (LocationStatus $s): string => $s->value, LocationStatus::cases()),
                        array_map(fn (LocationStatus $s): string => $s->label(), LocationStatus::cases()),
                    )),
            ])
            // Native selects above the table that apply at once (ADR-023), as on the union portal's lists.
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordActions([
                Action::make('close')->label(__('partners.locations.close'))->color('danger')
                    ->visible(fn (PartnerLocation $record): bool => $record->status === LocationStatus::Active)
                    ->requiresConfirmation()
                    ->modalHeading(fn (PartnerLocation $record): string => __('partners.locations.close_confirm', ['name' => $record->name]))
                    ->modalDescription(__('partners.locations.close_note'))
                    ->modalSubmitActionLabel(__('partners.locations.close'))
                    ->action(function (PartnerLocation $record): void {
                        try {
                            app(CloseLocation::class)->handle(self::actor(), $record);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();

                            return;
                        }
                        Notification::make()->success()->title(__('partners.locations.closed_done'))->send();
                    }),
            ])
            ->recordUrl(fn (PartnerLocation $record): string => self::getUrl('edit', ['record' => $record]))
            ->emptyStateHeading(__('partners.locations.empty'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocations::route('/'),
            'create' => CreateLocation::route('/create'),
            'edit' => EditLocation::route('/{record}/edit'),
            'import' => ImportLocations::route('/import'),
            'import-map' => MapLocationImport::route('/import/{import}/map'),
            'import-preview' => PreviewLocationImport::route('/import/{import}/preview'),
        ];
    }

    /**
     * The form for a new location: Monday to Friday 8am to 6pm, the weekend closed.
     *
     * @return array<string, mixed>
     */
    public static function blankState(): array
    {
        $hours = [];
        foreach (OpeningHours::DAYS as $day) {
            $weekend = in_array($day, ['sat', 'sun'], true);
            $hours[$day] = ['closed' => $weekend, 'open' => $weekend ? null : '08:00', 'close' => $weekend ? null : '18:00'];
        }

        return ['hours' => $hours];
    }

    /**
     * Fills the form from a location.
     *
     * @return array<string, mixed>
     */
    public static function formState(PartnerLocation $location): array
    {
        try {
            $week = OpeningHours::fromArray($location->hours);
        } catch (InvalidHours) {
            $week = OpeningHours::fromArray([]);
        }
        $hours = [];
        foreach (OpeningHours::DAYS as $day) {
            $span = $week->span($day);
            $hours[$day] = ['closed' => $span === null, 'open' => $span[0] ?? null, 'close' => $span[1] ?? null];
        }

        return [
            'name' => $location->name,
            'brand_id' => $location->brand_id === null ? null : (string) $location->brand_id,
            'address' => $location->address,
            'state' => $location->state,
            'lga' => $location->lga,
            'phone' => $location->phone_e164 === null ? null : phone_display($location->phone_e164),
            'lat' => $location->lat,
            'lng' => $location->lng,
            'hours' => $hours,
        ];
    }

    /**
     * Saves the form through SaveLocation, putting refusals on the form's fields.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(?PartnerLocation $location, array $data): PartnerLocation
    {
        return self::saveFor(self::actor(), self::tenant(), $location, $data);
    }

    /**
     * As save(), for any person and partner (staff setting up a partner, S4.24).
     *
     * @param  array<string, mixed>  $data
     */
    public static function saveFor(User $actor, Partner $partner, ?PartnerLocation $location, array $data): PartnerLocation
    {
        $text = fn (string $key): ?string => is_scalar($data[$key] ?? null) ? (string) $data[$key] : null;
        $hours = [];
        $missing = [];
        $days = is_array($data['hours'] ?? null) ? $data['hours'] : [];
        foreach (OpeningHours::DAYS as $day) {
            $row = is_array($days[$day] ?? null) ? $days[$day] : [];
            if ((bool) ($row['closed'] ?? false)) {
                $hours[$day] = [];

                continue;
            }
            $open = self::hhmm($row['open'] ?? null);
            $close = self::hhmm($row['close'] ?? null);
            if ($open === null || $close === null) {
                $missing["data.hours.{$day}.".($open === null ? 'open' : 'close')] = __('partners.locations.errors.hours.missing');

                continue;
            }
            $hours[$day] = [[$open, $close]];
        }
        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }

        try {
            return app(SaveLocation::class)->handle($actor, $partner, $location, new LocationData(
                name: (string) $text('name'),
                address: (string) $text('address'),
                state: (string) $text('state'),
                lga: $text('lga'),
                phone: $text('phone'),
                lat: $text('lat'),
                lng: $text('lng'),
                brand: is_numeric($data['brand_id'] ?? null) ? (int) $data['brand_id'] : null,
                hours: $hours,
            ));
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->errors() as $key => $errors) {
                $messages[match (true) {
                    $key === 'locations' => 'data.name',
                    str_starts_with($key, 'hours.') => 'data.'.$key.'.close',
                    default => 'data.'.$key,
                }] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * "Open today 8am to 8pm" or "Closed today", holiday hours included.
     */
    public static function today(PartnerLocation $location, ?CarbonImmutable $now = null): string
    {
        if ($location->status === LocationStatus::Closed) {
            return '—';
        }
        try {
            $span = OpeningHours::fromArray($location->hours)
                ->spanOn($now ?? CarbonImmutable::now(), HolidayHours::fromArray($location->holiday_hours));
        } catch (InvalidHours) {
            return '—';
        }

        return $span === null
            ? (string) __('partners.locations.closed_today')
            : (string) __('partners.locations.open_today', ['hours' => OpeningHours::range($span)]);
    }

    public static function mayManage(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, PartnerLocationPolicy::MANAGE, $tenant);
    }

    public static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public static function tenant(): Partner
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Partner, 404);

        return $tenant;
    }

    /**
     * The tenant's brands, id => name (one query per request).
     *
     * @return array<string, string>
     */
    private static function brandOptions(): array
    {
        $tenant = Filament::getTenant();
        if (! $tenant instanceof Partner) {
            return [];
        }

        /** @var array<string, string> */
        return once(fn (): array => PartnerBrand::query()->where('partner_id', $tenant->id)->orderBy('name')->pluck('name', 'id')
            ->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all());
    }

    /**
     * HH:MM from a time input ("08:00" or "08:00:00"), or null.
     */
    private static function hhmm(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(\d{2}:\d{2})(:\d{2})?$/', $value, $m) !== 1) {
            return null;
        }

        return $m[1];
    }
}
