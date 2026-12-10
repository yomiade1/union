<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Pages;

use App\Support\Phone\PhoneNumber;
use App\Support\Security\Mask;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\AddPartnerUser;
use Modules\Partners\Actions\ChangePartnerUser;
use Modules\Partners\Actions\InvitePartnerUser;
use Modules\Partners\Actions\RemovePartnerUser;
use Modules\Partners\Actions\SetPartnerUserLocations;
use Modules\Partners\Actions\SetStaffPhone;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerAccessRequest;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;
use Modules\Partners\Support\PhoneSignIn;
use Spatie\Permission\Models\Role;

/**
 * Team (S5.08, PTR-08, PARTNERS §8): the people of the current partner with
 * their role, shops ("All shops", or up to three names then "+ n more"),
 * status (Active, Invited, Removed) and last sign-in; emails masked. Invite
 * someone (name, email, role, shops), Change (role, shops) and Remove. Team
 * requests (S4.07) is a tab of this page; its badge shows here. Needs
 * partners.team.manage at the tenant.
 */
final class Team extends Page implements HasTable
{
    use InteractsWithTable;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.team';

    /** Shop names shown in a row before "+ n more". */
    public const int SHOPS_SHOWN = 3;

    protected static ?string $slug = 'team';

    protected static ?int $navigationSort = 60;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, AddPartnerUser::TEAM_MANAGE, $tenant);
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.team.title');
    }

    public function getTitle(): string
    {
        return __('partners.team.title');
    }

    /**
     * The team requests that can still be answered, or nothing (moved here from Team requests).
     */
    public static function getNavigationBadge(): ?string
    {
        $tenant = Filament::getTenant();
        if (! $tenant instanceof Partner) {
            return null;
        }
        $count = PartnerAccessRequest::query()->where('partner_id', $tenant->id)->open()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('partners::panels.partner.team')->viewData(fn (): array => self::tabs('team')),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * The Team and Team requests tabs.
     *
     * @return array{tabs: list<array{label: string, url: string, active: bool, badge: string|null}>}
     */
    public static function tabs(string $active): array
    {
        $partner = Filament::getTenant();
        abort_unless($partner instanceof Partner, 404);

        return ['tabs' => [
            ['label' => __('partners.team.title'), 'url' => self::getUrl(panel: 'partner', tenant: $partner), 'active' => $active === 'team', 'badge' => null],
            ['label' => __('partners.team_requests.title'), 'url' => TeamRequests::getUrl(panel: 'partner', tenant: $partner),
                'active' => $active === 'requests', 'badge' => self::getNavigationBadge()],
        ]];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invite')->label(__('partners.team.invite'))
                ->modalHeading(__('partners.team.invite'))
                ->modalSubmitActionLabel(__('partners.team.send_invite'))
                ->schema([
                    TextInput::make('name')->label(__('partners.team.name'))->required()->minLength(2)->maxLength(150)->autocomplete('off'),
                    TextInput::make('email')->label(__('partners.team.email'))->email()->maxLength(255)->autocomplete('off')
                        ->requiredWithout('phone')->helperText(__('partners.team.email_hint')),
                    // Cashier roles may be invited by phone instead and sign in with a text code (S5.09).
                    TextInput::make('phone')->label(__('partners.team.phone'))->tel()->maxLength(20)->autocomplete('off')
                        ->helperText(__('partners.team.phone_hint'))->visible(PhoneSignIn::enabled()),
                    ...$this->roleAndShops(),
                ])
                ->action(function (array $data): void {
                    $role = $this->role($data);
                    $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
                    try {
                        if ($email === '') {
                            app(InvitePartnerUser::class)->byPhone($this->actor(), $this->tenant(), (string) $data['name'], self::phone($data['phone'] ?? null), $role,
                                allLocations: ($data['all_locations'] ?? true) === true, locationIds: self::ids($data));
                        } else {
                            app(InvitePartnerUser::class)->handle($this->actor(), $this->tenant(), (string) $data['name'], $email, $role,
                                allLocations: ($data['all_locations'] ?? true) === true, locationIds: self::ids($data));
                        }
                    } catch (AuthorizationException) {
                        abort(403);
                    } catch (ValidationException $e) {
                        throw self::onForm($e);
                    }
                    Notification::make()->success()->title(__('partners.team.invited', ['name' => (string) $data['name']]))->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => PartnerUser::query()
                ->where('partner_user.partner_id', $this->tenant()->id)
                ->join('users', 'users.id', '=', 'partner_user.user_id')
                ->select('partner_user.*')
                ->with(['user', 'partner', 'role.permissions', 'locations' => fn ($q) => $q->where('partner_locations.status', LocationStatus::Active->value)->orderBy('partner_locations.name')])
                ->orderByRaw("case when partner_user.status = 'active' then 0 else 1 end")
                ->orderBy('users.name')
                ->orderBy('partner_user.id'))
            ->columns([
                TextColumn::make('name')->label(__('partners.team.name'))->weight('semibold')->wrap()
                    ->state(fn (PartnerUser $record): string => $record->user->name ?? ''),
                TextColumn::make('email')->label(__('partners.team.email'))
                    ->state(fn (PartnerUser $record): string => $record->user?->email !== null ? Mask::email($record->user->email)
                        : ($record->phone_e164 === null ? '' : Mask::phone($record->phone_e164))),
                TextColumn::make('role_name')->label(__('partners.team.role'))
                    ->state(fn (PartnerUser $record): string => $record->role->name ?? ''),
                TextColumn::make('shops')->label(__('partners.team.shops'))->wrap()
                    ->state(fn (PartnerUser $record): string => self::shopsText($record)),
                TextColumn::make('state')->label(__('partners.team.status'))->badge()
                    ->state(fn (PartnerUser $record): string => __('partners.team.statuses.'.self::status($record)))
                    ->color(fn (PartnerUser $record): string => match (self::status($record)) {
                        'active' => 'success', 'invited' => 'warning', default => 'gray',
                    }),
                TextColumn::make('last_seen')->label(__('partners.team.last_sign_in'))
                    ->state(fn (PartnerUser $record): string => $record->user?->last_seen_at?->diffForHumans() ?? __('partners.team.never')),
            ])
            ->recordActions([
                Action::make('change')->label(__('partners.team.change'))
                    ->visible(fn (PartnerUser $record): bool => $record->status === PartnerUserStatus::Active)
                    ->modalHeading(fn (PartnerUser $record): string => __('partners.team.change_heading', ['name' => $record->user->name ?? '']))
                    ->fillForm(fn (PartnerUser $record): array => [
                        'role' => $record->role_id,
                        'all_locations' => $record->all_locations,
                        'locations' => array_map('strval', SetPartnerUserLocations::chosen($record)),
                    ])
                    ->schema(fn (): array => $this->roleAndShops())
                    ->action(function (PartnerUser $record, array $data): void {
                        try {
                            app(ChangePartnerUser::class)->handle($this->actor(), $record, $this->role($data),
                                ($data['all_locations'] ?? true) === true, self::ids($data));
                        } catch (AuthorizationException) {
                            abort(403);
                        } catch (ValidationException $e) {
                            throw self::onForm($e);
                        }
                        Notification::make()->success()->title(__('partners.team.changed', ['name' => $record->user->name ?? '']))->send();
                    }),
                Action::make('phone')->label(__('partners.team.phone_action'))->color('gray')
                    ->visible(fn (PartnerUser $record): bool => PhoneSignIn::enabled() && PhoneSignIn::eligible($record))
                    ->modalHeading(fn (PartnerUser $record): string => __('partners.team.phone_heading', ['name' => $record->user->name ?? '']))
                    ->fillForm(fn (PartnerUser $record): array => ['phone' => $record->phone_e164 === null ? '' : PhoneNumber::fromE164($record->phone_e164)->national()])
                    ->schema([
                        TextInput::make('phone')->label(__('partners.team.phone'))->tel()->maxLength(20)->autocomplete('off')
                            ->helperText(__('partners.team.phone_clear_hint')),
                    ])
                    ->action(function (PartnerUser $record, array $data): void {
                        $typed = is_string($data['phone'] ?? null) ? trim($data['phone']) : '';
                        try {
                            app(SetStaffPhone::class)->handle($this->actor(), $record, $typed === '' ? null : self::phone($typed));
                        } catch (AuthorizationException) {
                            abort(403);
                        } catch (ValidationException $e) {
                            throw self::onForm($e);
                        }
                        Notification::make()->success()->title(__('partners.team.changed', ['name' => $record->user->name ?? '']))->send();
                    }),
                Action::make('remove')->label(__('partners.team.remove'))->color('danger')
                    ->visible(fn (PartnerUser $record): bool => $record->status === PartnerUserStatus::Active && $record->user_id !== auth()->id())
                    ->requiresConfirmation()
                    ->modalHeading(fn (PartnerUser $record): string => __('partners.team.remove_heading', ['name' => $record->user->name ?? '', 'business' => $this->tenant()->trading_name]))
                    ->modalSubmitActionLabel(__('partners.team.remove'))
                    ->action(function (PartnerUser $record): void {
                        try {
                            app(RemovePartnerUser::class)->handle($this->actor(), $record);
                        } catch (AuthorizationException) {
                            abort(403);
                        } catch (LogicException) {
                            return;
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();

                            return;
                        }
                        Notification::make()->success()->title(__('partners.team.removed', ['name' => $record->user->name ?? '']))->send();
                    }),
            ])
            ->paginated([25])
            ->emptyStateHeading(__('partners.team.empty'));
    }

    /**
     * "Active", "Invited" (has not set up the account yet) or "Removed".
     */
    public static function status(PartnerUser $row): string
    {
        if ($row->status === PartnerUserStatus::Removed) {
            return 'removed';
        }

        return $row->user?->status === UserStatus::Invited ? 'invited' : 'active';
    }

    /**
     * "All shops", or up to three shop names then "+ n more".
     */
    public static function shopsText(PartnerUser $row): string
    {
        if ($row->all_locations) {
            return __('partners.team.all_shops');
        }
        $names = $row->locations->pluck('name')->all();
        $shown = implode(', ', array_slice($names, 0, self::SHOPS_SHOWN));
        $more = count($names) - self::SHOPS_SHOWN;

        return $more > 0 ? $shown.' '.__('partners.team.more', ['count' => $more]) : $shown;
    }

    /**
     * Role select, "Works at all shops" and the shops list (shown when not all, a server round trip: CSP-safe).
     *
     * @return list<\Filament\Schemas\Components\Component>
     */
    private function roleAndShops(): array
    {
        return [
            Select::make('role')->label(__('partners.team.role'))->native()->required()
                ->options(PartnerRoles::options())->helperText(__('partners.team.role_hint')),
            Checkbox::make('all_locations')->label(__('partners.team.all_shops_box'))->default(true)->live(),
            CheckboxList::make('locations')->label(__('partners.team.shops'))
                ->options(fn (): array => PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)
                    ->where('partner_id', $this->tenant()->id)->where('status', LocationStatus::Active->value)
                    ->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn (mixed $name, int|string $id): array => [(string) $id => (string) $name])->all())
                ->visible(fn (Get $get): bool => $get('all_locations') !== true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function role(array $data): Role
    {
        $id = is_numeric($data['role'] ?? null) ? (int) $data['role'] : 0;
        $role = Role::query()->whereKey($id)->first();
        abort_unless($role instanceof Role && array_key_exists($id, PartnerRoles::options()), 422);

        return $role;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private static function ids(array $data): array
    {
        $ids = is_array($data['locations'] ?? null) ? $data['locations'] : [];

        return array_values(array_map(fn (mixed $id): int => (int) $id, array_filter($ids, 'is_numeric')));
    }

    /**
     * @throws ValidationException `phone` when the number cannot be read
     */
    private static function phone(mixed $typed): PhoneNumber
    {
        $phone = is_string($typed) ? PhoneNumber::tryParse($typed) : null;
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('partners.team.errors.phone')]);
        }

        return $phone;
    }

    private static function onForm(ValidationException $e): ValidationException
    {
        $messages = [];
        foreach ($e->errors() as $key => $errors) {
            $messages['mountedActions.0.data.'.$key] = $errors;
        }

        return ValidationException::withMessages($messages);
    }

    private function tenant(): Partner
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Partner, 404);

        return $tenant;
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
