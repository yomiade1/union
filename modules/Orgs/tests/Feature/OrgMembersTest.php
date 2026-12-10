<?php

declare(strict_types=1);

use Database\Seeders\RolesSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Orgs\Actions\AddOrgMember;
use Modules\Orgs\Actions\RemoveOrgMember;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Support\OrgAccess;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesSeeder::class);
    $this->tree = $this->organisationTree();
});

it('adds a union account with Union admin and audits it', function () {
    $staff = $this->staff(['core.admin.access', 'orgs.team.manage', 'orgs.scope.all']);
    $person = User::factory()->union()->withMfa()->create();

    $membership = app(AddOrgMember::class)->handle($staff, $this->tree['union'], $person, Role::findByName('Union admin', 'web'), 'General secretary');

    expect($membership->organisation_id)->toBe($this->tree['union']->id)
        ->and($membership->title)->toBe('General secretary')
        ->and(OrgAccess::canEnter($person, $this->tree['union']))->toBeTrue()
        ->and(OrgAccess::allows($person, 'orgs.team.manage', $this->tree['branch']))->toBeTrue()
        ->and(OrgAccess::allows($person, 'orgs.team.manage', $this->tree['other_union']))->toBeFalse()
        // Held in the organisation only: nothing on the platform.
        ->and(App\Support\Permissions\PlatformPermission::check($person, 'orgs.team.manage'))->toBeFalse();

    $entry = AuditEntry::query()->where('action', 'orgs.org_user.added')->sole();
    expect($entry->meta)->toMatchArray(['role' => 'Union admin', 'user' => $person->ulid])
        ->and($entry->actor_id)->toBe($staff->id);
});

it('refuses a platform role in an organisation', function () {
    $staff = $this->staff(['core.admin.access', 'orgs.team.manage', 'orgs.scope.all']);
    $person = User::factory()->union()->create();

    app(AddOrgMember::class)->handle($staff, $this->tree['union'], $person, Role::findByName('Finance', 'web'));
})->throws(ValidationException::class);

it('does not let a union admin give a role that can do more than they can', function () {
    $admin = $this->orgUser($this->tree['union'], ['orgs.portal.access', 'orgs.team.manage']);
    $person = User::factory()->union()->create();

    expect(fn () => app(AddOrgMember::class)->handle($admin, $this->tree['branch'], $person, Role::findByName('Union admin', 'web')))
        ->toThrow(AuthorizationException::class);

    $limited = Role::findOrCreate('Branch helper', 'web');
    $limited->forceFill(['context' => 'organisation'])->save();
    $limited->givePermissionTo('orgs.portal.access');
    app(AddOrgMember::class)->handle($admin, $this->tree['branch'], $person, $limited);
    expect(OrgAccess::canEnter($person, $this->tree['branch']))->toBeTrue();

    // Not in a sibling union.
    expect(fn () => app(AddOrgMember::class)->handle($admin, $this->tree['other_branch'], User::factory()->union()->create(), $limited))
        ->toThrow(AuthorizationException::class);
});

it('ends portal access on removal and audits it', function () {
    $admin = $this->orgUser($this->tree['union'], ['orgs.portal.access', 'orgs.team.manage']);
    $person = $this->orgUser($this->tree['branch'], ['orgs.portal.access']);
    expect(OrgAccess::canEnter($person, $this->tree['branch']))->toBeTrue();

    $membership = OrgUser::query()->where('user_id', $person->id)->sole();
    app(RemoveOrgMember::class)->handle($admin, $membership);

    expect(OrgAccess::canEnter($person, $this->tree['branch']))->toBeFalse()
        ->and(OrgUser::query()->where('user_id', $person->id)->exists())->toBeFalse()
        ->and(DB::table('model_has_roles')->where('model_id', $person->id)->exists())->toBeFalse();
    $entry = AuditEntry::query()->where('action', 'orgs.org_user.removed')->sole();
    expect($entry->meta['user'])->toBe($person->ulid)
        ->and($entry->before['roles'])->toHaveCount(1);
});

it('does not let a branch admin remove people elsewhere', function () {
    $branchAdmin = $this->orgUser($this->tree['branch'], ['orgs.portal.access', 'orgs.team.manage']);
    $unionAdmin = $this->orgUser($this->tree['union'], ['orgs.portal.access']);

    app(RemoveOrgMember::class)->handle($branchAdmin, OrgUser::query()->where('user_id', $unionAdmin->id)->sole());
})->throws(AuthorizationException::class);

it('adds only union accounts', function () {
    $staff = $this->staff(['core.admin.access', 'orgs.team.manage', 'orgs.scope.all']);

    app(AddOrgMember::class)->handle($staff, $this->tree['union'], $this->member(), Role::findByName('Union admin', 'web'));
})->throws(ValidationException::class);

it('seeds the organisation roles once', function () {
    $this->seed(RolesSeeder::class);

    expect(Role::query()->where('name', 'Union admin')->count())->toBe(1)
        ->and(Role::findByName('Union admin', 'web')->getAttribute('context'))->toBe('organisation')
        // S3.02 adds members.members.view and members.approvals.manage to Branch admin (M3 plan, names table).
        ->and(Role::findByName('Branch admin', 'web')->permissions->pluck('name')->sort()->values()->all())
        // M5 S5.10 adds offers.services.view.
        ->toBe(['members.approvals.manage', 'members.members.view', 'offers.services.view', 'orgs.dashboard.view', 'orgs.portal.access'])
        ->and(Role::findByName('Admin', 'web')->getAttribute('context'))->toBe('platform')
        ->and(Role::findByName('Admin', 'web')->hasPermissionTo('orgs.scope.all'))->toBeTrue();
});

it('lists the people of an organisation with their roles there on the admin edit page', function () {
    $person = $this->orgUser($this->tree['union'], ['orgs.portal.access'], ['name' => 'Adaeze Okafor']);
    $this->orgUser($this->tree['other_union'], ['orgs.portal.access'], ['name' => 'Musa Bello']);
    $this->asStaff(['orgs.organisations.view', 'orgs.organisations.manage', 'orgs.scope.all']);

    Livewire\Livewire::test(Modules\Orgs\Panels\Admin\Resources\OrganisationResource\RelationManagers\MembersRelationManager::class, [
        'ownerRecord' => $this->tree['union'],
        'pageClass' => Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\EditOrganisation::class,
    ])
        ->assertSee('Adaeze Okafor')
        ->assertSee('Test role')
        ->assertDontSee('Musa Bello');
    expect($person->type->value)->toBe('union');
});
