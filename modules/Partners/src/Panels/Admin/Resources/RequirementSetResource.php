<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\SaveRequirementSet;
use Modules\Partners\Data\RequirementSetData;
use Modules\Partners\Enums\PartnerTier;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages\CreateRequirementSet;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages\EditRequirementSet;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages\ListRequirementSets;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages\RequirementSetHistory;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\RelationManagers\RequirementsRelationManager;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\RelationManagers\ReviewItemsRelationManager;

/**
 * Admin → Partners → Requirements (S4.09, PTR-02, ADR-039): requirement sets,
 * who each applies to, their requirements and a read-only version history.
 * Every change goes through SaveRequirementSet, SaveRequirement or
 * RetireRequirement, so a change applies to the next resolve at once. Native
 * selects and checkbox lists only (ADR-023). Needs partners.requirements.manage.
 */
final class RequirementSetResource extends Resource
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.requirements';

    /** The applies_to lists, in the order the form and the summary show them. */
    private const array LISTS = ['types', 'tiers', 'categories', 'states'];

    protected static ?string $model = RequirementSet::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'partners/requirements';

    protected static ?string $recordRouteKeyName = 'ulid';

    /** No global search: its results box is not CSP-safe (ADR-023). */
    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('partners.admin.requirements.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('partners.admin.requirements.many');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.admin.requirements.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('partners.nav.partners');
    }

    public static function canViewAny(): bool
    {
        return self::mayManage();
    }

    public static function canCreate(): bool
    {
        return self::mayManage();
    }

    public static function canView(Model $record): bool
    {
        return self::mayManage();
    }

    public static function canEdit(Model $record): bool
    {
        return self::mayManage();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /**
     * @return Builder<RequirementSet>
     */
    public static function getEloquentQuery(): Builder
    {
        return RequirementSet::query()->withCount([
            'requirements' => fn (Builder|HasMany $query) => $query->whereNull('retired_at')->reorder(),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        $terms = app(Terms::class);

        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label(__('partners.admin.requirements.name'))->required()->maxLength(120),
                TextInput::make('priority')->label(__('partners.admin.requirements.priority'))
                    ->helperText(__('partners.admin.requirements.priority_hint'))
                    ->integer()->minValue(1)->maxValue(1000)->required()->default(100),
                Textarea::make('description')->label(__('partners.admin.requirements.description'))->maxLength(500)->rows(2)->columnSpanFull(),
                Toggle::make('active')->label(__('partners.admin.requirements.active'))
                    ->helperText(__('partners.admin.requirements.active_hint'))->default(true),
            ]),
            Section::make(__('partners.admin.requirements.applies_to'))
                ->description(__('partners.admin.requirements.applies_hint'))
                ->schema([
                    CheckboxList::make('types')->label(__('partners.admin.requirements.types'))
                        ->options(fn (): array => $terms->options('partner_type'))->columns(2),
                    CheckboxList::make('tiers')->label(__('partners.admin.requirements.tiers'))
                        ->options(self::tierOptions())->columns(3),
                    CheckboxList::make('categories')->label(__('partners.admin.requirements.categories'))
                        ->options(fn (): array => $terms->options('partner_category'))->columns(2),
                    CheckboxList::make('states')->label(__('partners.admin.requirements.states'))
                        ->options(NigerianStates::options())->columns(3),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->paginated([25])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('name')->label(__('partners.admin.requirements.name'))->sortable()
                    ->description(fn (RequirementSet $record): ?string => $record->description),
                TextColumn::make('applies_to')->label(__('partners.admin.requirements.applies_to'))->wrap()
                    ->state(fn (RequirementSet $record): string => self::appliesToSummary($record->applies_to)),
                TextColumn::make('requirements_count')->label(__('partners.admin.requirements.count')),
                TextColumn::make('version')->label(__('partners.admin.requirements.version')),
                TextColumn::make('active')->label(__('partners.admin.requirements.status'))->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->formatStateUsing(fn (bool $state): string => __('partners.admin.requirements.'.($state ? 'is_active' : 'is_inactive'))),
                TextColumn::make('updated_at')->label(__('partners.admin.requirements.updated'))->since()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('active')->label(__('partners.admin.requirements.status'))->native()
                    ->trueLabel(__('partners.admin.requirements.is_active'))
                    ->falseLabel(__('partners.admin.requirements.is_inactive')),
            ])
            ->recordActions([
                Action::make('history')->label(__('partners.admin.requirements.history'))->link()
                    ->icon(Heroicon::OutlinedClock)
                    ->url(fn (RequirementSet $record): string => self::getUrl('history', ['record' => $record])),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [RequirementsRelationManager::class, ReviewItemsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRequirementSets::route('/'),
            'create' => CreateRequirementSet::route('/create'),
            'edit' => EditRequirementSet::route('/{record}/edit'),
            'history' => RequirementSetHistory::route('/{record}/history'),
        ];
    }

    /**
     * Who a set applies to, in words: "Regulated business · Lagos", or "Everyone".
     *
     * @param  array<array-key, mixed>  $appliesTo
     */
    public static function appliesToSummary(array $appliesTo): string
    {
        $terms = app(Terms::class);
        $names = [
            'types' => $terms->options('partner_type'),
            'tiers' => self::tierOptions(),
            'categories' => $terms->options('partner_category'),
            'states' => NigerianStates::options(),
        ];

        $parts = [];
        foreach (self::LISTS as $list) {
            $values = is_array($appliesTo[$list] ?? null) ? $appliesTo[$list] : [];
            $labels = array_map(fn (mixed $value): string => $names[$list][(string) $value] ?? (string) $value, $values);
            if ($labels !== []) {
                $parts[] = implode(', ', $labels);
            }
        }

        return $parts === [] ? __('partners.admin.requirements.everyone') : implode(' · ', $parts);
    }

    /**
     * The form state of a set: its applies_to lists as four checkbox lists.
     *
     * @return array<string, mixed>
     */
    public static function formState(RequirementSet $set): array
    {
        $state = [
            'name' => $set->name,
            'description' => $set->description,
            'priority' => $set->priority,
            'active' => $set->active,
        ];
        foreach (self::LISTS as $list) {
            $state[$list] = $set->applies_to[$list] ?? [];
        }

        return $state;
    }

    /**
     * Saves the form through SaveRequirementSet; its errors land on the form fields.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function save(?RequirementSet $set, array $data): RequirementSet
    {
        $appliesTo = [];
        foreach (self::LISTS as $list) {
            $appliesTo[$list] = array_values(array_map('strval', is_array($data[$list] ?? null) ? $data[$list] : []));
        }
        $description = $data['description'] ?? null;

        try {
            return app(SaveRequirementSet::class)->handle(self::actor(), $set, new RequirementSetData(
                name: is_string($data['name'] ?? null) ? $data['name'] : '',
                description: is_string($description) ? $description : null,
                appliesTo: $appliesTo,
                priority: is_numeric($data['priority'] ?? null) ? (int) $data['priority'] : 0,
                active: (bool) ($data['active'] ?? false),
            ));
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->errors() as $key => $errors) {
                $field = str_starts_with($key, 'applies_to.') ? 'data.'.explode('.', $key)[1] : 'data.'.($key === 'applies_to' ? 'types' : $key);
                $messages[$field] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    public static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private static function tierOptions(): array
    {
        $options = [];
        foreach (PartnerTier::cases() as $tier) {
            $options[$tier->value] = $tier->label();
        }

        return $options;
    }

    private static function mayManage(): bool
    {
        $user = auth()->user();

        // The admin panel runs with no permission team, so can() is the platform check (loaded once per request).
        return $user instanceof User && $user->can(SaveRequirementSet::PERMISSION);
    }
}
