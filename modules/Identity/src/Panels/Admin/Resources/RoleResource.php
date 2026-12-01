<?php

declare(strict_types=1);

namespace Modules\Identity\Panels\Admin\Resources;

use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Panels\Admin\Reauth;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\CreateRole;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\EditRole;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\ListRoles;
use Modules\Identity\Support\PermissionLabels;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Role;

/**
 * Roles and their permissions, as a matrix grouped by module
 * (identity.roles.manage). The Owner role always holds every permission. A role
 * is for platform staff, for unions and branches or for partners (chosen when it
 * is made); the matrix of an organisation role lists only the manifests'
 * org_permissions, and that of a partner role only their partner_permissions.
 */
final class RoleResource extends Resource
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'identity.admin.roles';

    protected static ?string $model = Role::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'roles';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('identity.roles.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('identity.roles.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('identity.nav.people');
    }

    /**
     * @return Builder<Role>
     */
    public static function getEloquentQuery(): Builder
    {
        return Role::query()->whereNull('organisation_id')->where('guard_name', Roles::GUARD)->with('permissions');
    }

    public static function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (array_keys(app(PermissionLabels::class)->grouped()) as $module) {
            $sections[] = CheckboxList::make(self::field($module))
                ->label($module)
                ->options(fn (Get $get): array => app(PermissionLabels::class)->grouped(self::context($get))[$module] ?? [])
                ->visible(fn (Get $get): bool => (app(PermissionLabels::class)->grouped(self::context($get))[$module] ?? []) !== [])
                ->columns(2)
                ->live()
                ->bulkToggleable();
        }

        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label(__('identity.roles.name'))->required()->maxLength(80),
                Select::make('context')->label(__('identity.roles.context'))
                    ->helperText(__('identity.roles.context_hint'))
                    ->native()
                    ->options([
                        RoleContext::Platform->value => __('identity.roles.contexts.platform'),
                        RoleContext::Organisation->value => __('identity.roles.contexts.organisation'),
                        RoleContext::Partner->value => __('identity.roles.contexts.partner'),
                    ])
                    ->default(RoleContext::Platform->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->disabledOn('edit'),
                Text::make(fn (Get $get): string => app(PermissionLabels::class)->summary(self::selected($get)))
                    ->key('summary'),
            ]),
            Section::make(__('identity.roles.permissions'))->schema($sections),
            Section::make()->schema([Reauth::field()]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('identity.roles.name'))->searchable(),
                TextColumn::make('context')->label(__('identity.roles.context'))->badge()
                    ->formatStateUsing(fn (Role $record): string => __('identity.roles.contexts.'.RoleContext::of($record)->value)),
                TextColumn::make('summary')->label(__('identity.roles.can'))->wrap()
                    ->state(fn (Role $record): string => $record->name === Roles::OWNER
                        ? __('identity.roles.owner_summary')
                        : app(PermissionLabels::class)->summary(array_values(array_filter($record->permissions->pluck('name')->all(), is_string(...))))),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }

    /**
     * The form field holding one module's permissions.
     */
    public static function field(string $module): string
    {
        return 'permissions_'.Str::slug($module, '_');
    }

    /**
     * Form state for a role's permissions, split by module field.
     *
     * @param  list<string>  $permissions
     * @return array<string, list<string>>
     */
    public static function permissionState(array $permissions): array
    {
        $state = [];
        foreach (app(PermissionLabels::class)->grouped() as $module => $options) {
            $state[self::field($module)] = array_values(array_intersect(array_keys($options), $permissions));
        }

        return $state;
    }

    /**
     * Every permission chosen in the form.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function permissionsFrom(array $data): array
    {
        $chosen = [];
        foreach (app(PermissionLabels::class)->grouped() as $module => $options) {
            $values = $data[self::field($module)] ?? [];
            foreach (is_array($values) ? $values : [] as $value) {
                if (is_string($value) && array_key_exists($value, $options)) {
                    $chosen[] = $value;
                }
            }
        }

        return array_values(array_unique($chosen));
    }

    /**
     * The context chosen in the form (create) or stored on the role (edit).
     */
    public static function context(Get $get): RoleContext
    {
        $value = $get('context');

        return is_string($value) ? (RoleContext::tryFrom($value) ?? RoleContext::Platform) : RoleContext::Platform;
    }

    /**
     * The context chosen in submitted form data.
     *
     * @param  array<string, mixed>  $data
     */
    public static function contextFrom(array $data): RoleContext
    {
        $value = $data['context'] ?? null;

        return is_string($value) ? (RoleContext::tryFrom($value) ?? RoleContext::Platform) : RoleContext::Platform;
    }

    /**
     * @return list<string>
     */
    private static function selected(Get $get): array
    {
        $data = [];
        foreach (array_keys(app(PermissionLabels::class)->grouped()) as $module) {
            $data[self::field($module)] = $get(self::field($module));
        }

        return self::permissionsFrom($data);
    }
}
