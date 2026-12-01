<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources;

use App\Support\Security\Mask;
use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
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
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\CreatePartnerOnBehalf;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Data\AssistedPartnerData;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Http\Requests\ApplicationRequest;
use Modules\Partners\Models\Partner;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\CreatePartner;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\EditPartnerDetails;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\ListPartners;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\ViewPartner;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\RelationManagers\LocationsRelationManager;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Scopes\PartnerScope;
use UnitEnum;

/**
 * Admin → Partners → Partners (S4.24, PTR-13, PARTNERS §14): every partner
 * with type, state, status, whether our team set it up, when it was sent and
 * when its review is due; filters above the table (native selects) and a
 * search by trading name that never goes into the address bar. The contact
 * email is masked here and shown in full only on the partner's page. Staff
 * with partners.partners.manage set up a partner on its behalf (Create), fill
 * in its details and locations and invite its owner to finish. Needs
 * partners.partners.view. No global search (ADR-023).
 */
final class PartnerResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.partners';

    protected static ?string $model = Partner::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'partners';

    protected static ?string $recordRouteKeyName = 'ulid';

    /** No global search: its results box is not CSP-safe (ADR-023). */
    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('partners.admin.partners.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('partners.admin.partners.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.admin.partners.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('partners.nav.partners');
    }

    /**
     * Every page and action asks here, with platform permissions (the admin panel has no permission team, so can() is
     * the platform check): viewing needs partners.partners.view, setting up a partner also partners.partners.manage.
     * Partners are never edited or deleted through Filament's own pages.
     */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);
        $allowed = match ($action) {
            'viewAny', 'view' => self::may(PartnerPolicy::VIEW),
            'create' => self::may(PartnerPolicy::VIEW) && self::may(PartnerPolicy::MANAGE),
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * @return Builder<Partner>
     */
    public static function getEloquentQuery(): Builder
    {
        return Partner::query()->withoutGlobalScope(PartnerScope::class)->with('type');
    }

    public static function form(Schema $schema): Schema
    {
        $terms = app(Terms::class);

        return $schema->columns(1)->components([
            Section::make(__('partners.admin.partners.business'))->key('business')->columns(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('business_name')->label(__('partners.admin.partners.fields.business_name'))->required()->maxLength(ApplicationRequest::NAME_MAX),
                Select::make('type')->label(__('partners.admin.partners.fields.type'))->native()->required()
                    ->placeholder(__('partners.admin.partners.choose'))->options($terms->options('partner_type')),
                Select::make('category')->label(__('partners.admin.partners.fields.category'))->native()->required()
                    ->placeholder(__('partners.admin.partners.choose'))->options($terms->options('partner_category')),
                Select::make('state')->label(__('partners.admin.partners.fields.state'))->native()->required()
                    ->placeholder(__('partners.admin.partners.choose'))->options(NigerianStates::options()),
                TextInput::make('locations')->label(__('partners.admin.partners.fields.locations'))->required()->integer()
                    ->minValue(1)->maxValue(ApplicationRequest::LOCATIONS_MAX)->default(1),
            ]),
            Section::make(__('partners.admin.partners.contact'))->key('contact')->columns(['default' => 1, 'sm' => 2])
                ->description(__('partners.admin.partners.contact_hint'))->schema([
                    TextInput::make('contact_name')->label(__('partners.admin.partners.fields.contact_name'))->required()->maxLength(ApplicationRequest::CONTACT_MAX),
                    TextInput::make('phone')->label(__('partners.admin.partners.fields.phone'))->tel()->required()->maxLength(20),
                    TextInput::make('email')->label(__('partners.admin.partners.fields.email'))->email()->required()->maxLength(ApplicationRequest::EMAIL_MAX),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw('review_due_at asc nulls last')->orderByDesc('created_at')->orderByDesc('id'))
            ->paginated([25])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('trading_name')->label(__('partners.admin.partners.columns.name'))->weight('semibold')->wrap()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereLike('trading_name', '%'.$search.'%')),
                TextColumn::make('type_label')->label(__('partners.admin.partners.columns.type'))
                    ->state(fn (Partner $record): string => $record->type?->label() ?? ''),
                TextColumn::make('state')->label(__('partners.admin.partners.columns.state'))
                    ->formatStateUsing(fn (string $state): string => NigerianStates::name($state)),
                TextColumn::make('status')->label(__('partners.admin.partners.columns.status'))->badge()
                    ->formatStateUsing(fn (PartnerStatus $state): string => $state->label())
                    ->color(fn (PartnerStatus $state): string => self::statusColour($state)),
                TextColumn::make('assisted')->label(__('partners.admin.partners.columns.assisted'))
                    ->formatStateUsing(fn (bool $state): string => $state ? __('partners.agreements.yes') : __('partners.agreements.no')),
                TextColumn::make('contact_email')->label(__('partners.admin.partners.columns.email'))
                    ->formatStateUsing(fn (string $state): string => Mask::email($state)),
                TextColumn::make('submitted_at')->label(__('partners.admin.partners.columns.submitted'))
                    ->formatStateUsing(fn (mixed $state): string => self::date($state))->placeholder('—'),
                TextColumn::make('review_due_at')->label(__('partners.admin.partners.columns.review_due'))
                    ->formatStateUsing(fn (mixed $state): string => self::date($state))->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('partners.admin.partners.columns.status'))->native()
                    ->options(array_combine(
                        array_map(fn (PartnerStatus $s): string => $s->value, PartnerStatus::cases()),
                        array_map(fn (PartnerStatus $s): string => $s->label(), PartnerStatus::cases()),
                    )),
                SelectFilter::make('type')->label(__('partners.admin.partners.columns.type'))->native()
                    ->options(fn (): array => app(Terms::class)->options('partner_type'))
                    ->query(fn (Builder $query, array $data): Builder => is_string($data['value'] ?? null) && $data['value'] !== ''
                        ? $query->where('type_term_id', app(Terms::class)->find('partner_type', $data['value'])->id ?? 0)
                        : $query),
                SelectFilter::make('state')->label(__('partners.admin.partners.columns.state'))->native()
                    ->options(NigerianStates::options()),
                SelectFilter::make('assisted')->label(__('partners.admin.partners.columns.assisted'))->native()
                    ->options(['1' => __('partners.agreements.yes'), '0' => __('partners.agreements.no')])
                    ->query(fn (Builder $query, array $data): Builder => ($data['value'] ?? null) === null || $data['value'] === ''
                        ? $query
                        : $query->where('assisted', (bool) $data['value'])),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordUrl(fn (Partner $record): string => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__('partners.admin.partners.empty'));
    }

    public static function getRelations(): array
    {
        return [LocationsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartners::route('/'),
            'create' => CreatePartner::route('/create'),
            'view' => ViewPartner::route('/{record}'),
            'details' => EditPartnerDetails::route('/{record}/details'),
        ];
    }

    /**
     * Saves the create form through CreatePartnerOnBehalf; its errors land on the form fields.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function create(array $data): Partner
    {
        $text = fn (string $key): string => is_scalar($data[$key] ?? null) ? (string) $data[$key] : '';

        try {
            return app(CreatePartnerOnBehalf::class)->handle(self::actor(), new AssistedPartnerData(
                businessName: $text('business_name'),
                type: $text('type'),
                category: $text('category'),
                state: $text('state'),
                locations: $text('locations'),
                contactName: $text('contact_name'),
                phone: $text('phone'),
                email: $text('email'),
            ));
        } catch (ValidationException $e) {
            throw self::onForm($e);
        }
    }

    /**
     * Moves an action's errors onto the page form's fields (data.*).
     */
    public static function onForm(ValidationException $e, string $prefix = 'data.'): ValidationException
    {
        $messages = [];
        foreach ($e->errors() as $key => $errors) {
            $messages[$prefix.$key] = $errors;
        }

        return ValidationException::withMessages($messages);
    }

    public static function statusColour(PartnerStatus $status): string
    {
        return match ($status) {
            PartnerStatus::Live, PartnerStatus::Approved => 'success',
            PartnerStatus::Submitted, PartnerStatus::InReview => 'info',
            PartnerStatus::ChangesRequested, PartnerStatus::Paused => 'warning',
            PartnerStatus::Suspended, PartnerStatus::Offboarded => 'danger',
            default => 'gray',
        };
    }

    /**
     * "8 Jan 2027" in Lagos time, or an empty string.
     */
    public static function date(mixed $at): string
    {
        return $at instanceof DateTimeInterface
            ? CarbonImmutable::instance($at)->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j M Y')
            : '';
    }

    public static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public static function may(string $permission): bool
    {
        $user = auth()->user();

        // The admin panel runs with no permission team, so can() is the platform check.
        return $user instanceof User && $user->can($permission);
    }
}
