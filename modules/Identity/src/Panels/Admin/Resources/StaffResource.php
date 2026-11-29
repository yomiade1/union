<?php

declare(strict_types=1);

namespace Modules\Identity\Panels\Admin\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Actions\AssignRole;
use Modules\Identity\Actions\SuspendUser;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Panels\Admin\Reauth;
use Modules\Identity\Panels\Admin\Resources\StaffResource\Pages\ListStaff;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Role;

/**
 * Staff accounts: invite, give roles, suspend (identity.staff.view / identity.staff.manage).
 */
final class StaffResource extends Resource
{
    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'identity.admin.staff';

    protected static ?string $model = User::class;

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $slug = 'staff';

    protected static ?string $recordRouteKeyName = 'ulid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('identity.staff.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('identity.staff.title');
    }

    public static function getNavigationGroup(): string
    {
        return __('identity.nav.people');
    }

    /**
     * @return Builder<User>
     */
    public static function getEloquentQuery(): Builder
    {
        return User::query()->where('type', UserType::Staff)->with('roles');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('identity.staff.name'))->searchable()->sortable(),
                TextColumn::make('email')->label(__('identity.staff.email'))->searchable(),
                TextColumn::make('status')->label(__('identity.staff.status'))->badge()
                    ->formatStateUsing(fn (UserStatus $state): string => __('identity.staff.statuses.'.$state->value)),
                TextColumn::make('roles.name')->label(__('identity.staff.roles'))->badge(),
            ])
            ->recordActions([
                Action::make('roles')
                    ->label(__('identity.staff.change_roles'))
                    ->visible(fn (User $record): bool => auth()->user()?->can('update', $record) === true)
                    ->fillForm(fn (User $record): array => ['roles' => $record->getRoleNames()->all()])
                    ->schema([
                        CheckboxList::make('roles')->label(__('identity.staff.roles'))
                            ->options(fn (): array => self::roleOptions()),
                        Reauth::field(),
                    ])
                    ->action(function (User $record, array $data, Action $action): void {
                        if (! Reauth::confirm($data)) {
                            $action->halt();
                        }
                        $roles = is_array($data['roles'] ?? null) ? array_values(array_map(strval(...), $data['roles'])) : [];

                        try {
                            app(AssignRole::class)->handle(self::actor(), $record, $roles);
                        } catch (AuthorizationException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title(__('identity.staff.roles_saved'))->send();
                    }),
                Action::make('suspend')
                    ->label(__('identity.staff.suspend'))
                    ->color('danger')
                    ->visible(fn (User $record): bool => $record->status !== UserStatus::Suspended && auth()->user()?->can('suspend', $record) === true)
                    ->requiresConfirmation()
                    ->modalDescription(__('identity.staff.suspend_effects'))
                    ->action(function (User $record): void {
                        app(SuspendUser::class)->handle(self::actor(), $record);

                        Notification::make()->success()->title(__('identity.staff.suspended'))->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaff::route('/'),
        ];
    }

    /**
     * Platform roles only: organisation roles are held in an organisation (ADR-028).
     *
     * @return array<string, string>
     */
    public static function roleOptions(): array
    {
        /** @var array<string, string> */
        return Role::query()->whereNull('organisation_id')->where('guard_name', Roles::GUARD)
            ->where('context', RoleContext::Platform->value)->orderBy('name')->pluck('name', 'name')->all();
    }

    public static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
