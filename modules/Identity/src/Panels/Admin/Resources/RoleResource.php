<?php

declare(strict_types=1);

namespace Modules\Identity\Panels\Admin\Resources;

use BackedEnum;
use Filament\Forms\Components\CheckboxList;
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
use Modules\Identity\Panels\Admin\Reauth;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\CreateRole;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\EditRole;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\ListRoles;
use Modules\Identity\Support\PermissionLabels;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Role;

/**
 * Platform roles and their permissions, as a matrix grouped by module
 * (identity.roles.manage). The Owner role always holds every permission.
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
        foreach (app(PermissionLabels::class)->grouped() as $module => $permissions) {
            $sections[] = CheckboxList::make(self::field($module))
                ->label($module)
                ->options($permissions)
                ->columns(2)
                ->live()
                ->bulkToggleable();
        }

        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label(__('identity.roles.name'))->required()->maxLength(80),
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
