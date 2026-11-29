<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources\OrganisationResource\RelationManagers;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Models\User;
use Modules\Orgs\Actions\InviteOrgAdmin;
use Modules\Orgs\Actions\RemoveOrgMember;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;
use Modules\Orgs\Support\OrgAccess;
use Spatie\Permission\Models\Role;

/**
 * The people of an organisation with their roles there, on the edit page.
 * Invite admin adds someone by email with an organisation role (InviteOrgAdmin);
 * Remove takes their roles here away (RemoveOrgMember).
 */
final class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('orgs.members.title');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('view', $ownerRecord) === true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('orgs.members.one'))
            ->pluralModelLabel(__('orgs.members.title'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('user')->addSelect([
                'role_names' => DB::table('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('model_has_roles.model_id', 'org_user.user_id')
                    ->whereColumn('model_has_roles.organisation_id', 'org_user.organisation_id')
                    ->where('model_has_roles.model_type', (new User)->getMorphClass())
                    ->selectRaw("string_agg(roles.name, ', ' order by roles.name)"),
            ]))
            ->defaultSort('id')
            ->emptyStateHeading(__('orgs.members.empty'))
            ->columns([
                TextColumn::make('user.name')->label(__('orgs.members.name')),
                TextColumn::make('user.email')->label(__('orgs.members.email')),
                TextColumn::make('role_names')->label(__('orgs.members.roles')),
                TextColumn::make('title')->label(__('orgs.members.job_title')),
                IconColumn::make('is_primary')->label(__('orgs.members.is_primary'))->boolean(),
            ])
            ->headerActions([
                Action::make('invite')
                    ->label(__('orgs.members.invite'))
                    ->visible(fn (): bool => $this->mayManage())
                    ->modalHeading(fn (): string => __('orgs.members.invite_heading', ['organisation' => $this->organisation()->name]))
                    ->modalDescription(__('orgs.members.invite_effect'))
                    ->modalSubmitActionLabel(__('orgs.members.invite_send'))
                    ->schema([
                        TextInput::make('name')->label(__('orgs.members.name'))->required()->maxLength(120),
                        TextInput::make('email')->label(__('orgs.members.email'))->email()->required()->maxLength(254),
                        Select::make('role')->label(__('orgs.members.role'))->native()->required()
                            ->options(fn (): array => Role::query()->where('context', RoleContext::Organisation->value)
                                ->orderBy('name')->pluck('name', 'id')->all()),
                    ])
                    ->action(function (array $data, Action $action): void {
                        $role = Role::query()->where('context', RoleContext::Organisation->value)->whereKey($data['role'] ?? null)->firstOrFail();

                        try {
                            $user = app(InviteOrgAdmin::class)->handle(OrganisationResource::actor(), $this->organisation(),
                                (string) ($data['name'] ?? ''), (string) ($data['email'] ?? ''), $role);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title((string) (collect($e->errors())->flatten()->first() ?? $e->getMessage()))->send();
                            $action->halt();

                            return;
                        } catch (AuthorizationException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                            $action->halt();

                            return;
                        }

                        Notification::make()->success()->title(__('orgs.members.invited', ['name' => (string) $user->name]))->send();
                    }),
            ])
            ->recordActions([
                Action::make('remove')
                    ->label(__('orgs.members.remove'))
                    ->color('danger')
                    ->visible(fn (): bool => $this->mayManage())
                    ->requiresConfirmation()
                    ->modalHeading(fn (OrgUser $record): string => __('orgs.members.remove_heading', [
                        'name' => (string) $record->user->name,
                        'organisation' => $this->organisation()->name,
                    ]))
                    ->modalDescription(fn (): string => __('orgs.members.remove_effect', ['organisation' => $this->organisation()->name]))
                    ->action(function (OrgUser $record, Action $action): void {
                        try {
                            app(RemoveOrgMember::class)->handle(OrganisationResource::actor(), $record);
                        } catch (AuthorizationException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title(__('orgs.members.removed', ['name' => (string) $record->user->name]))->send();
                    }),
            ]);
    }

    private function organisation(): Organisation
    {
        $owner = $this->getOwnerRecord();
        abort_unless($owner instanceof Organisation, 404);

        return $owner;
    }

    private function mayManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && OrgAccess::allows($user, 'orgs.team.manage', $this->organisation());
    }
}
