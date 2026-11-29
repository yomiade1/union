<?php

declare(strict_types=1);

use Database\Seeders\RolesSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Orgs\Actions\InviteOrgAdmin;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Notifications\OrgAdminInvited;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\EditOrganisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\RelationManagers\MembersRelationManager;
use Modules\Orgs\Scopes\OrgScope;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Notification::fake();
    $this->seed(RolesSeeder::class);
    $this->tree = $this->organisationTree();
});

function unionAdminRole(): Role
{
    return Role::findByName('Union admin', 'web');
}

function membershipExists(int $orgId, int $userId): bool
{
    return OrgUser::query()->withoutGlobalScope(OrgScope::class)->where('organisation_id', $orgId)->where('user_id', $userId)->exists();
}

it('creates an invited union user with a membership and a signed link for a new email', function () {
    $user = app(InviteOrgAdmin::class)->handle('system', $this->tree['union'], 'Bola Adeyemi', ' Bola@Example.com ', unionAdminRole());

    expect($user->type)->toBe(UserType::Union)
        ->and($user->status)->toBe(UserStatus::Invited)
        ->and($user->email)->toBe('bola@example.com')
        ->and(membershipExists($this->tree['union']->id, $user->id))->toBeTrue();

    Notification::assertSentTo($user, OrgAdminInvited::class, fn (OrgAdminInvited $n): bool => $n->url !== null
        && str_contains($n->url, '/invitation/'.$user->ulid) && str_contains($n->url, 'signature='));

    $audit = AuditEntry::query()->where('action', 'orgs.admin.invited')->sole();
    expect(json_encode($audit->after))->not->toContain('bola@example.com');
});

it('adds an existing union user and tells them by email', function () {
    $existing = User::factory()->union()->withMfa()->create(['email' => 'ada@example.com']);

    $user = app(InviteOrgAdmin::class)->handle('system', $this->tree['other_union'], 'Ada', 'ada@example.com', unionAdminRole());

    expect($user->id)->toBe($existing->id)
        ->and($user->fresh()->status)->toBe(UserStatus::Active)
        ->and(membershipExists($this->tree['other_union']->id, $existing->id))->toBeTrue()
        ->and(User::query()->where('email', 'ada@example.com')->count())->toBe(1);
    Notification::assertSentTo($existing, OrgAdminInvited::class, fn (OrgAdminInvited $n): bool => $n->url === null);
});

it('refuses an email used by a staff account', function () {
    $staff = $this->staff(['core.admin.access']);

    app(InviteOrgAdmin::class)->handle('system', $this->tree['union'], 'Someone', (string) $staff->email, unionAdminRole());
})->throws(ValidationException::class, 'This email is already used by another kind of account.');

it('invites from the people list on the organisation page', function () {
    $this->asStaff(['orgs.organisations.view', 'orgs.organisations.manage', 'orgs.scope.all', 'orgs.team.manage',
        'orgs.portal.access', 'orgs.dashboard.view', 'orgs.agreement.accept']);

    Livewire::test(MembersRelationManager::class, ['ownerRecord' => $this->tree['union'], 'pageClass' => EditOrganisation::class])
        ->callAction(TestAction::make('invite')->table(), data: [
            'name' => 'Chidi Okafor',
            'email' => 'chidi@example.com',
            'role' => unionAdminRole()->id,
        ])
        ->assertHasNoActionErrors();

    $user = User::query()->where('email', 'chidi@example.com')->sole();
    expect(membershipExists($this->tree['union']->id, $user->id))->toBeTrue();
});

it('sets the password from the link and sends the person to the union sign-in', function () {
    $user = app(InviteOrgAdmin::class)->handle('system', $this->tree['union'], 'Bola Adeyemi', 'bola@example.com', unionAdminRole());
    $url = null;
    Notification::assertSentTo($user, OrgAdminInvited::class, function (OrgAdminInvited $n) use (&$url): bool {
        $url = $n->url;

        return true;
    });

    $this->post((string) $url, ['password' => 'river stone 2026', 'password_confirmation' => 'river stone 2026'])
        ->assertRedirect('/union/login');

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

it('names the invite button for what it does', function () {
    $this->asStaff(['orgs.organisations.view', 'orgs.organisations.manage', 'orgs.scope.all', 'orgs.team.manage',
        'orgs.portal.access', 'orgs.dashboard.view', 'orgs.agreement.accept']);

    Livewire::test(MembersRelationManager::class, ['ownerRecord' => $this->tree['union'], 'pageClass' => EditOrganisation::class])
        ->assertActionExists(TestAction::make('invite')->table(), fn (Filament\Actions\Action $action): bool => $action->getModalSubmitAction()?->getLabel() === 'Send invitation');
});
