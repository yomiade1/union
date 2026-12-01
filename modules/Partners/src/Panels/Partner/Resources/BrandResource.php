<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Resources;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Core\Http\Controllers\PublicImageController;
use Modules\Core\Media\Media;
use Modules\Core\Settings\Schema as CoreSchema;
use Modules\Core\Taxonomy\Term;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SaveBrand;
use Modules\Partners\Checklist\Handlers\BrandTask;
use Modules\Partners\Data\BrandData;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Panels\Partner\Resources\BrandResource\Pages\CreateBrand;
use Modules\Partners\Panels\Partner\Resources\BrandResource\Pages\EditBrand;
use Modules\Partners\Panels\Partner\Resources\BrandResource\Pages\ListBrands;
use Modules\Partners\Policies\PartnerBrandPolicy;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\RestrictedCategories;
use UnitEnum;

/**
 * Brands in the partner portal (S4.18, PTR-04, PARTNERS §14 multi-brand): the
 * current partner's brands with logo (initials tile when none, DESIGN §3),
 * name, primary badge and categories; add and edit with a name, a description
 * per language and categories; the logo on the edit page (a native upload
 * form). Needs partners.brands.manage at the tenant. Not tenant-scoped by
 * Filament (PartnerScope limits rows) and not globally searchable (ADR-023).
 */
final class BrandResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.brands';

    protected static ?string $model = PartnerBrand::class;

    protected static bool $isScopedToTenant = false;

    protected static bool $isGloballySearchable = false;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'brands';

    protected static ?string $recordRouteKeyName = 'ulid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('partners.brands.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('partners.brands.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.brands.title');
    }

    /**
     * Every page and action asks here: partners.brands.manage at the tenant, and a record of the tenant. The
     * model policy is not used, because its create() needs the partner (PartnerBrandPolicy). Deleting is the
     * edit page's own action (DeleteBrand), never Filament's.
     */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);
        $allowed = match ($action) {
            'viewAny', 'create' => self::mayManage(),
            'view', 'update' => self::mayManage() && $record instanceof PartnerBrand && $record->partner_id === self::tenant()->id,
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * @return Builder<PartnerBrand>
     */
    public static function getEloquentQuery(): Builder
    {
        $tenant = Filament::getTenant();

        return PartnerBrand::query()->where('partner_id', $tenant instanceof Partner ? $tenant->id : 0);
    }

    public static function form(Schema $schema): Schema
    {
        $locales = CoreSchema::LOCALES;

        return $schema->columns(1)->components([
            TextInput::make('name')->label(__('partners.brands.name'))
                ->required()->minLength(SaveBrand::NAME_MIN)->maxLength(SaveBrand::NAME_MAX),
            Section::make(__('partners.brands.description_title'))
                ->description(__('partners.brands.description_hint', ['min' => BrandTask::DESCRIPTION_MIN, 'max' => PartnerBrand::DESCRIPTION_MAX]))
                ->schema(array_map(fn (string $locale): Textarea => Textarea::make('description.'.$locale)
                    ->label($locale === 'en'
                        ? (string) __('partners.brands.description_en')
                        : (string) __('partners.brands.description_other', ['language' => __('core.locales.'.$locale)]))
                    ->rows($locale === 'en' ? 4 : 3)
                    ->maxLength(PartnerBrand::DESCRIPTION_MAX)
                    ->live(onBlur: true)
                    ->helperText(fn (Get $get): string => __('partners.brands.counter', [
                        'count' => mb_strlen(trim((string) $get('description.'.$locale))),
                        'max' => PartnerBrand::DESCRIPTION_MAX,
                    ])), $locales)),
            CheckboxList::make('categories')->label(__('partners.brands.categories'))
                ->options(fn (): array => self::categoryOptions())
                ->columns(['default' => 1, 'sm' => 2]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('logo')->orderByDesc('is_primary')->orderBy('name'))
            ->columns([
                ViewColumn::make('logo')->label(__('partners.brands.logo'))
                    ->view('partners::panels.partner.brand-tile'),
                TextColumn::make('name')->label(__('partners.brands.name'))->weight('semibold'),
                TextColumn::make('is_primary')->label(__('partners.brands.primary_column'))->badge()
                    ->state(fn (PartnerBrand $record): ?string => $record->is_primary ? (string) __('partners.brands.primary') : null)
                    ->color('success'),
                TextColumn::make('category_term_ids')->label(__('partners.brands.categories'))
                    ->state(fn (PartnerBrand $record): string => self::categoryNames($record)),
            ])
            ->recordUrl(fn (PartnerBrand $record): string => self::getUrl('edit', ['record' => $record]))
            ->paginated(false)
            ->emptyStateHeading(__('partners.brands.empty'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBrands::route('/'),
            'create' => CreateBrand::route('/create'),
            'edit' => EditBrand::route('/{record}/edit'),
        ];
    }

    /**
     * Fills the form from a brand.
     *
     * @return array<string, mixed>
     */
    public static function formState(PartnerBrand $brand): array
    {
        $description = [];
        foreach (CoreSchema::LOCALES as $locale) {
            $description[$locale] = $brand->description[$locale] ?? '';
        }

        return [
            'name' => $brand->name,
            'description' => $description,
            'categories' => array_map('strval', $brand->category_term_ids),
        ];
    }

    /**
     * Saves the form through SaveBrand, putting refusals on the form's fields.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(?PartnerBrand $brand, array $data): PartnerBrand
    {
        $description = is_array($data['description'] ?? null) ? $data['description'] : [];
        $categories = is_array($data['categories'] ?? null) ? $data['categories'] : [];

        try {
            return app(SaveBrand::class)->handle(self::actor(), self::tenant(), $brand, new BrandData(
                name: is_string($data['name'] ?? null) ? $data['name'] : '',
                description: array_map(fn (mixed $text): ?string => is_string($text) ? $text : null, $description),
                categories: array_values(array_map('intval', array_filter($categories, is_numeric(...)))),
            ));
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->errors() as $key => $errors) {
                $messages[$key === 'brands' ? 'data.name' : 'data.'.$key] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * The logo's 128 px address, or null when the brand has none.
     */
    public static function logoUrl(PartnerBrand $brand): ?string
    {
        $media = $brand->logo_media_id === null ? null : $brand->logo;

        return $media instanceof Media && $media->visibility === 'public' ? PublicImageController::url($media, '128') : null;
    }

    /**
     * Up to two initials for the tile shown when a brand has no logo.
     */
    public static function initials(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)), array_slice($words, 0, 2));

        return implode('', $letters);
    }

    public static function mayManage(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, PartnerBrandPolicy::MANAGE, $tenant);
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
     * Active partner categories a brand may take (not restricted), id => name.
     *
     * @return array<array-key, string>
     */
    private static function categoryOptions(): array
    {
        $options = [];
        foreach (Term::query()->where('taxonomy', 'partner_category')->where('active', true)->orderBy('sort')->get() as $term) {
            if (! RestrictedCategories::refuses($term->slug)) {
                $options[(string) $term->id] = $term->label();
            }
        }
        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    private static function categoryNames(PartnerBrand $brand): string
    {
        if ($brand->category_term_ids === []) {
            return '';
        }
        // One query for every row of the list (once() is per request, and reset between tests).
        /** @var array<int, string> $all */
        $all = once(fn (): array => Term::query()->where('taxonomy', 'partner_category')->get()
            ->mapWithKeys(fn (Term $term): array => [$term->id => $term->label()])->all());

        $names = array_values(array_filter(array_map(fn (int $id): ?string => $all[$id] ?? null, $brand->category_term_ids)));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return implode(', ', $names);
    }
}
