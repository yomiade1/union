<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Identity\Models\User;
use Modules\Orgs\Actions\SetOrganisationStatus;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\CreateOrganisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\EditOrganisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\ListOrganisations;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\OrganisationSettings;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\RelationManagers\MembersRelationManager;
use Modules\Orgs\Support\NigerianStates;

/**
 * The organisation tree (ORG-01): list in tree order, add, rename, pause and
 * make active again, and each organisation's settings (CFG-01). Selects are
 * native (ADR-023). Needs orgs.organisations.view; changes need
 * orgs.organisations.manage.
 */
final class OrganisationResource extends Resource
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'orgs.admin.organisations';

    protected static ?string $model = Organisation::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'organisations';

    protected static ?string $recordRouteKeyName = 'ulid';

    /** No global search: its results box is not CSP-safe (ADR-023). */
    protected static bool $isGloballySearchable = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('orgs.resource.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('orgs.resource.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('orgs.nav.unions');
    }

    public static function form(Schema $schema): Schema
    {
        $editing = $schema->getOperation() === 'edit';

        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('type')->label(__('orgs.resource.type'))->native()
                    ->options(self::typeOptions())
                    ->required()
                    ->live()
                    ->disabled($editing)->dehydrated(! $editing),
                Select::make('parent_id')->label(__('orgs.resource.parent'))->native()
                    ->placeholder(fn (Get $get): string => (string) __((self::typeFrom($get('type'))?->canHaveParent(null) ?? true) ? 'orgs.resource.parent_none' : 'orgs.resource.parent_choose'))
                    ->helperText($editing ? null : (string) __('orgs.resource.parent_hint'))
                    ->options(fn (Get $get, ?Organisation $record): array => $record !== null
                        ? ($record->parent === null ? [] : [$record->parent->id => $record->parent->name])
                        : self::parentOptions(self::typeFrom($get('type'))))
                    ->required(fn (Get $get): bool => ! $editing && ! (self::typeFrom($get('type'))?->canHaveParent(null) ?? true))
                    ->validationMessages(['required' => __('orgs.errors.parent_required')])
                    ->disabled($editing)->dehydrated(! $editing),
                TextInput::make('name')->label(__('orgs.resource.name'))->required()->maxLength(150),
                TextInput::make('short_name')->label(__('orgs.resource.short_name'))->helperText(__('orgs.resource.short_name_hint'))->maxLength(30),
                TextInput::make('slug')->label(__('orgs.resource.slug'))->helperText(__('orgs.resource.slug_hint'))
                    ->maxLength(80)->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/'),
                Select::make('state')->label(__('orgs.resource.state'))->native()->options(NigerianStates::options()),
                TextInput::make('lga')->label(__('orgs.resource.lga'))->maxLength(80),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('path')
            ->columns([
                TextColumn::make('name')->label(__('orgs.resource.name'))->searchable()
                    ->extraAttributes(fn (Organisation $record): array => ['class' => self::indent($record->depth)])
                    ->description(fn (Organisation $record): ?string => $record->short_name),
                TextColumn::make('type')->label(__('orgs.resource.type'))->badge()->color('gray')
                    ->formatStateUsing(fn (OrganisationType $state): string => $state->label()),
                TextColumn::make('state')->label(__('orgs.resource.state'))
                    ->formatStateUsing(fn (?string $state): string => $state === null ? '' : NigerianStates::name($state)),
                TextColumn::make('status')->label(__('orgs.resource.status'))->badge()
                    ->color(fn (OrganisationStatus $state): string => $state->colour())
                    ->formatStateUsing(fn (OrganisationStatus $state): string => $state->label()),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('orgs.resource.type'))->native()->options(self::typeOptions()),
                SelectFilter::make('status')->label(__('orgs.resource.status'))->native()->options(self::statusOptions()),
                SelectFilter::make('state')->label(__('orgs.resource.state'))->native()->options(NigerianStates::options()),
            ])
            ->recordActions([
                Action::make('settings')->label(__('orgs.resource.settings'))->link()
                    ->url(fn (Organisation $record): string => self::getUrl('settings', ['record' => $record])),
                EditAction::make(),
                self::statusAction('suspend', OrganisationStatus::Suspended),
                self::statusAction('reactivate', OrganisationStatus::Active),
            ]);
    }

    public static function getRelations(): array
    {
        return [MembersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrganisations::route('/'),
            'create' => CreateOrganisation::route('/create'),
            'edit' => EditOrganisation::route('/{record}/edit'),
            'settings' => OrganisationSettings::route('/{record}/settings'),
        ];
    }

    /**
     * Organisations that can hold a new organisation of $type, in tree order.
     *
     * @return array<int, string>
     */
    public static function parentOptions(?OrganisationType $type): array
    {
        if ($type === null) {
            return [];
        }

        $types = array_values(array_filter($type->allowedParents()));
        if ($types === []) {
            return [];
        }

        $options = [];
        foreach (Organisation::query()->whereIn('type', $types)->orderBy('path')->get(['id', 'name', 'type']) as $organisation) {
            $options[$organisation->id] = $organisation->name.' ('.$organisation->type->label().')';
        }

        return $options;
    }

    /**
     * Padding by depth, capped at 4 levels. Whole class names, so the theme build finds them.
     */
    public static function indent(int $depth): string
    {
        return match (min($depth, 4)) {
            0 => 'ps-0',
            1 => 'ps-4',
            2 => 'ps-8',
            3 => 'ps-12',
            default => 'ps-16',
        };
    }

    public static function typeFrom(mixed $state): ?OrganisationType
    {
        return $state instanceof OrganisationType ? $state : (is_string($state) ? OrganisationType::tryFrom($state) : null);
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
    private static function typeOptions(): array
    {
        $options = [];
        foreach (OrganisationType::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $options = [];
        foreach (OrganisationStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    private static function statusAction(string $name, OrganisationStatus $status): Action
    {
        $suspend = $status === OrganisationStatus::Suspended;

        return Action::make($name)
            ->label(__('orgs.resource.'.$name))
            ->color($suspend ? 'danger' : 'gray')
            ->visible(fn (Organisation $record): bool => ($suspend ? $record->status !== OrganisationStatus::Suspended : $record->status === OrganisationStatus::Suspended)
                && auth()->user()?->can('changeStatus', $record) === true)
            ->requiresConfirmation()
            ->modalHeading(fn (Organisation $record): string => __('orgs.resource.'.$name.'_heading', ['name' => $record->name]))
            ->modalDescription(fn (Organisation $record): string => __('orgs.resource.'.($suspend ? 'suspend_effect' : 'reactivate_effect'), ['name' => $record->name]))
            ->schema([
                Textarea::make('reason')->label(__('orgs.resource.reason'))->helperText(__('orgs.resource.reason_hint'))
                    ->required()->maxLength(500)->rows(2),
            ])
            ->action(function (Organisation $record, array $data) use ($status, $suspend): void {
                app(SetOrganisationStatus::class)->handle(self::actor(), $record, $status, (string) ($data['reason'] ?? ''));

                Notification::make()->success()
                    ->title(__('orgs.resource.'.($suspend ? 'suspended' : 'reactivated'), ['name' => $record->name]))
                    ->send();
            });
    }
}
