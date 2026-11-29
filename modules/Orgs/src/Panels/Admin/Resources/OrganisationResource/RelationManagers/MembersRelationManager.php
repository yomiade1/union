<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources\OrganisationResource\RelationManagers;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Orgs\Actions\RemoveOrgMember;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;
use Modules\Orgs\Support\OrgAccess;

/**
 * The people of an organisation with their roles there, on the edit page.
 * Remove takes their roles here away (RemoveOrgMember). Adding people is the
 * union admin invitation (S2.11).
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
