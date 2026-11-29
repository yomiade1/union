<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Orgs\Actions\CreateOrganisation;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;
use Modules\Orgs\Panels\Union\Pages\AgreementPage;
use Modules\Orgs\Panels\Union\Pages\Dashboard;
use Modules\Orgs\Support\OrgContext;

/*
 * S2.13 scope review (ADR-028): Organisation's ancestor lookups and its parent()
 * relation ignore OrgScope. These tests check that nothing a branch-scoped person
 * can reach shows a parent union's or a sibling's data, beyond the documented
 * exception (the union's name on the agreement page).
 */

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $sibling = app(CreateOrganisation::class)->handle('system', new OrganisationData(
        type: OrganisationType::Branch, name: 'Gbagada General Branch', parent: $this->tree['council'], state: 'LA',
    ));
    $sibling->forceFill(['status' => OrganisationStatus::Active])->save();
    $this->sibling = $sibling;
});

it('shows a branch admin no name above or beside the branch on the dashboard', function () {
    $this->asUnionAdmin($this->tree['branch']);

    $this->get('/union/'.$this->tree['branch']->ulid)->assertOk()
        ->assertSee($this->tree['branch']->name)
        ->assertDontSee($this->tree['union']->name)
        ->assertDontSee($this->tree['council']->name)
        ->assertDontSee($this->tree['federation']->name)
        ->assertDontSee($this->sibling->name)
        ->assertDontSee($this->tree['other_branch']->name);
});

it('does not open a sibling branch for a branch admin', function () {
    $this->asUnionAdmin($this->tree['branch']);

    $this->get('/union/'.$this->sibling->ulid)->assertNotFound();
    $this->get('/union/'.$this->sibling->ulid.'/agreement')->assertNotFound();
});

it('lists only the branch in a branch admin\'s organisation switcher', function () {
    $user = $this->asUnionAdmin($this->tree['branch']);

    expect($user->getTenants(Filament::getPanel('union'))->pluck('id')->all())->toBe([$this->tree['branch']->id]);
});

it('names only the union on a branch\'s agreement page and lets the branch admin sign nothing', function () {
    $this->tree['union']->forceFill(['agreement_accepted_at' => null, 'agreement_version' => null])->save();
    $this->asUnionAdmin($this->tree['branch'], ['orgs.agreement.accept']);

    $this->get('/union/'.$this->tree['branch']->ulid.'/agreement')->assertOk()
        ->assertSee($this->tree['union']->name)
        ->assertDontSee($this->tree['council']->name)
        ->assertDontSee($this->sibling->name)
        ->assertSee(__('orgs.agreement.waiting', ['union' => $this->tree['union']->name]))
        ->assertDontSee(__('orgs.agreement.button'));

    Livewire::test(AgreementPage::class)->call('accept')->assertForbidden();
    expect($this->tree['union']->refresh()->agreement_accepted_at)->toBeNull();
});

it('keeps the parent relation the only way up, and the parent\'s own relations inside the branch', function () {
    $this->orgUser($this->tree['union'], ['orgs.portal.access']);
    $context = app(OrgContext::class);
    $context->tree($this->tree['branch']);

    try {
        $branch = Organisation::query()->findOrFail($this->tree['branch']->id);

        expect(Organisation::query()->pluck('id')->all())->toBe([$this->tree['branch']->id])
            ->and(Organisation::query()->find($this->sibling->id))->toBeNull()
            ->and(Organisation::query()->where('ulid', $this->tree['union']->ulid)->exists())->toBeFalse()
            // The settings cascade needs the parent; what hangs off it stays scoped.
            ->and($branch->parent?->id)->toBe($this->tree['council']->id)
            ->and($branch->parent?->children->pluck('id')->all())->toBe([$this->tree['branch']->id])
            ->and($branch->parent?->parent?->memberships)->toHaveCount(0)
            ->and(OrgUser::query()->where('organisation_id', $this->tree['union']->id)->exists())->toBeFalse();
    } finally {
        $context->none();
    }
});

it('renders the dashboard component for the branch only', function () {
    $this->asUnionAdmin($this->tree['branch']);

    Livewire::test(Dashboard::class)->assertOk()
        ->assertSee($this->tree['branch']->name)
        ->assertDontSee($this->tree['union']->name);
});

it('does not open an organisation\'s settings or applications for staff without orgs.scope.all', function () {
    $this->asStaff(['orgs.organisations.view', 'orgs.organisations.manage', 'core.settings.view']);

    $this->get(OrganisationResource::getUrl('settings', ['record' => $this->tree['branch']]))->assertNotFound();
    $this->get(OrganisationResource::getUrl('settings', ['record' => $this->tree['union']]))->assertNotFound();
    $this->get(OrganisationApplicationResource::getUrl('index'))->assertForbidden();
});
