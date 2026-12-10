<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Pages;

use App\Support\Security\Mask;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\AddPartnerUser;
use Modules\Partners\Actions\ApprovePartnerAccess;
use Modules\Partners\Actions\DeclinePartnerAccess;
use Modules\Partners\Enums\AccessRequestStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerAccessRequest;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;
use Spatie\Permission\Models\Role;

/**
 * Team requests (S4.07; a tab of Team since S5.08): people who asked to join the current partner's team.
 * Pending requests only, oldest first; one older than
 * partners.access_requests.expire_days shows as expired with no actions.
 * Approve picks any partner role but Partner owner (Business manager first);
 * decline takes an optional note. Needs partners.team.manage at the tenant.
 */
final class TeamRequests extends Page implements HasTable
{
    use InteractsWithTable;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.team_requests';

    public const int NOTE_MAX = 500;

    protected static ?string $slug = 'team-requests';

    /** A tab of Team since S5.08: no nav entry; the badge shows on Team. */
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, AddPartnerUser::TEAM_MANAGE, $tenant);
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.team_requests.title');
    }

    public function getTitle(): string
    {
        return __('partners.team_requests.title');
    }

    /**
     * The number of requests that can still be answered, or nothing.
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

    /**
     * Partner roles a request can be approved as: every one but Partner owner, id => name.
     *
     * @return array<int, string>
     */
    public static function roleOptions(): array
    {
        return array_filter(PartnerRoles::options(), fn (string $name): bool => $name !== PartnerRoles::OWNER);
    }

    public static function defaultRole(): ?int
    {
        $id = array_search(PartnerRoles::MANAGER, self::roleOptions(), true);

        return is_int($id) ? $id : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('partners::panels.partner.team')->viewData(fn (): array => Team::tabs('requests')),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => PartnerAccessRequest::query()
                ->where('partner_id', $this->tenant()->id)
                ->where('status', AccessRequestStatus::Pending->value)
                ->orderBy('created_at')
                ->orderBy('id'))
            ->columns([
                TextColumn::make('name')->label(__('partners.team_requests.name')),
                TextColumn::make('email')->label(__('partners.team_requests.email'))
                    ->formatStateUsing(fn (string $state): string => Mask::email($state)),
                TextColumn::make('created_at')->label(__('partners.team_requests.asked_on'))->date('j M Y'),
                TextColumn::make('state')->label(__('partners.team_requests.state'))->badge()
                    ->state(fn (PartnerAccessRequest $record): string => $record->isExpired() ? __('partners.team_requests.expired') : __('partners.team_requests.waiting'))
                    ->color(fn (PartnerAccessRequest $record): string => $record->isExpired() ? 'gray' : 'warning'),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('partners.team_requests.approve'))
                    ->visible(fn (PartnerAccessRequest $record): bool => $record->isOpen())
                    ->modalHeading(fn (PartnerAccessRequest $record): string => __('partners.team_requests.approve_heading', ['name' => $record->name]))
                    ->modalSubmitActionLabel(__('partners.team_requests.approve'))
                    ->schema([
                        Select::make('role')->label(__('partners.team_requests.role'))->native()->required()
                            ->options(self::roleOptions())->default(self::defaultRole()),
                    ])
                    ->action(fn (PartnerAccessRequest $record, array $data) => $this->approve($record, (int) $data['role'])),
                Action::make('decline')
                    ->label(__('partners.team_requests.decline'))
                    ->color('gray')
                    ->visible(fn (PartnerAccessRequest $record): bool => $record->isOpen())
                    ->modalHeading(fn (PartnerAccessRequest $record): string => __('partners.team_requests.decline_heading', ['name' => $record->name]))
                    ->modalDescription(__('partners.team_requests.decline_body'))
                    ->modalSubmitActionLabel(__('partners.team_requests.decline'))
                    ->schema([
                        Textarea::make('note')->label(__('partners.team_requests.note'))->maxLength(self::NOTE_MAX)->rows(3),
                    ])
                    ->action(fn (PartnerAccessRequest $record, array $data) => $this->decline($record, is_string($data['note'] ?? null) ? $data['note'] : null)),
            ])
            ->paginated([25])
            ->emptyStateHeading(__('partners.team_requests.empty'));
    }

    private function approve(PartnerAccessRequest $request, int $roleId): void
    {
        $role = Role::query()->whereKey($roleId)->first();
        abort_unless($role instanceof Role && array_key_exists($roleId, self::roleOptions()), 422);

        try {
            app(ApprovePartnerAccess::class)->handle($this->actor(), $request, $role);
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            Notification::make()->danger()->title(__('partners.team_requests.expired_done'))->send();

            return;
        } catch (ValidationException $e) {
            Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }

        Notification::make()->success()->title(__('partners.team_requests.approved', ['name' => $request->name]))->send();
    }

    private function decline(PartnerAccessRequest $request, ?string $note): void
    {
        try {
            app(DeclinePartnerAccess::class)->handle($this->actor(), $request, $note);
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            Notification::make()->danger()->title(__('partners.team_requests.expired_done'))->send();

            return;
        }

        Notification::make()->success()->title(__('partners.team_requests.declined', ['name' => $request->name]))->send();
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
