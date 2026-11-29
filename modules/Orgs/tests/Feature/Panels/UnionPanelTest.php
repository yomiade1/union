<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Modules\Identity\Models\User;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Http\Middleware\ApplyTenantOrgContext;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Support\OrgContext;
use Modules\Orgs\Support\OrgContextMode;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

function dashboardUrl(Organisation $org): string
{
    return '/union/'.$org->ulid;
}

it('sends a guest to the union sign-in page', function () {
    $this->get('/union')->assertRedirect('/union/login');
    $this->get('/union/login')->assertOk()->assertSee('data-help="identity.signin.form"', false);
});

it('refuses staff', function () {
    $this->actingAs($this->staff(['core.admin.access', 'orgs.scope.all', 'orgs.portal.access']));

    $this->get(dashboardUrl($this->tree['union']))->assertForbidden();
});

it('sends a union account without an authenticator app to set one up', function () {
    $user = $this->orgUser($this->tree['union'], ['orgs.portal.access', 'orgs.dashboard.view']);
    $user->forceFill(['app_authentication_secret' => null])->save();
    $this->actingAs($user);

    $this->get(dashboardUrl($this->tree['union']))->assertRedirect('/union/multi-factor-authentication/set-up');
});

it('lands a union admin on their organisation\'s dashboard', function () {
    $this->asUnionAdmin($this->tree['union']);

    $this->get('/union')->assertRedirect(dashboardUrl($this->tree['union']));
    $this->get(dashboardUrl($this->tree['union']))->assertOk()
        ->assertSee('<h1', false)
        ->assertSee($this->tree['union']->name)
        ->assertSee('Union in Lagos')
        ->assertSee('Your dashboard fills up as members join. Member approvals start here in the next update.')
        ->assertSee('data-help="orgs.union.dashboard"', false)
        ->assertSee('fi-tenant-menu', false);
    expect($this->tree['union']->getCurrentTenantLabel())->toBe('Union');
});

it('lists only the person\'s organisations in the switcher', function () {
    $user = $this->asUnionAdmin($this->tree['union']);
    $this->asUnionAdmin($this->tree['other_union']);
    $this->actingAs($user);
    OrgUser::query()->create(['organisation_id' => $this->tree['branch']->id, 'user_id' => $user->id]);

    expect($user->getTenants(Filament::getPanel('union'))->pluck('id')->all())
        ->toBe([$this->tree['union']->id, $this->tree['branch']->id]);

    $this->get(dashboardUrl($this->tree['union']))->assertOk()
        ->assertSee($this->tree['branch']->name)
        ->assertDontSee($this->tree['other_union']->name);
});

it('refuses another union\'s organisation', function () {
    $this->asUnionAdmin($this->tree['union']);

    $this->get(dashboardUrl($this->tree['other_union']))->assertNotFound();
    $this->get(dashboardUrl($this->tree['other_branch']))->assertNotFound();
});

it('refuses a suspended union', function () {
    $this->asUnionAdmin($this->tree['union']);
    $this->tree['union']->forceFill(['status' => OrganisationStatus::Suspended])->save();

    $this->get(dashboardUrl($this->tree['union']))->assertNotFound();
});

it('shows a branch admin their branch only', function () {
    $this->asUnionAdmin($this->tree['branch']);

    $this->get(dashboardUrl($this->tree['branch']))->assertOk()->assertSee($this->tree['branch']->name);
    $this->get(dashboardUrl($this->tree['union']))->assertNotFound();
    $this->get(dashboardUrl($this->tree['council']))->assertNotFound();
});

it('limits rows to the tenant\'s tree and checks roles held there inside the panel', function () {
    $user = $this->asUnionAdmin($this->tree['union']);
    $seen = null;
    $rows = null;
    $allowed = null;

    // The middleware itself, with the tenant set as Filament sets it.
    Filament::setTenant($this->tree['union']);
    $request = Illuminate\Http\Request::create(dashboardUrl($this->tree['union']));
    $request->setUserResolver(fn () => $user);
    app(ApplyTenantOrgContext::class)->handle($request, function () use (&$seen, &$rows, &$allowed, $user) {
        $seen = app(OrgContext::class)->mode();
        $rows = Organisation::query()->orderBy('path')->pluck('id')->all();
        $allowed = $user->can('orgs.dashboard.view');

        return response('ok');
    });

    expect($seen)->toBe(OrgContextMode::Tree)
        ->and($rows)->toBe([$this->tree['union']->id, $this->tree['council']->id, $this->tree['branch']->id])
        ->and($allowed)->toBeTrue();

    app(ApplyTenantOrgContext::class)->terminate($request, response('ok'));
    expect(app(OrgContext::class)->mode())->toBe(OrgContextMode::None)
        ->and(getPermissionsTeamId())->toBeNull();
});

it('keeps union accounts out of the admin panel', function () {
    $this->asUnionAdmin($this->tree['union']);

    $this->get('/admin')->assertForbidden();
});

it('lets only active union accounts into the panel', function () {
    $panel = Filament::getPanel('union');
    $active = User::factory()->union()->make();
    $suspended = User::factory()->union()->suspended()->make();

    expect($active->canAccessPanel($panel))->toBeTrue()
        ->and($suspended->canAccessPanel($panel))->toBeFalse()
        ->and(User::factory()->member()->make()->canAccessPanel($panel))->toBeFalse()
        ->and(User::factory()->make()->canAccessPanel($panel))->toBeFalse();
});
