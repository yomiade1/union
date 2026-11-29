<?php

declare(strict_types=1);

use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;
use Modules\Orgs\Support\OrgContext;
use Modules\Orgs\Support\OrgContextMode;

it('keeps organisations inside the scope', function () {
    $this->assertCannotSeeAcrossScope(Organisation::class, fn (Organisation $org): Organisation => $org);
});

it('keeps organisation people inside the scope', function () {
    $this->assertCannotSeeAcrossScope(OrgUser::class, fn (Organisation $org): OrgUser => OrgUser::query()->create([
        'organisation_id' => $org->id,
        'user_id' => Modules\Identity\Models\User::factory()->union()->create()->id,
    ]));
});

it('starts with no filter', function () {
    expect(app(OrgContext::class)->mode())->toBe(OrgContextMode::None);
});

it('shows admin staff without orgs.scope.all no organisations, and all of them with it', function () {
    $tree = $this->organisationTree();

    $this->asStaff(['orgs.organisations.view']);
    $this->get(OrganisationResource::getUrl('index'))->assertOk()
        ->assertDontSee($tree['union']->name)
        ->assertDontSee($tree['other_branch']->name);
    expect(app(OrgContext::class)->mode())->toBe(OrgContextMode::None);

    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all']);
    $this->get(OrganisationResource::getUrl('index'))->assertOk()
        ->assertSee($tree['union']->name)
        ->assertSee($tree['other_branch']->name);
});

it('does not open another organisation\'s page for staff without orgs.scope.all', function () {
    $tree = $this->organisationTree();
    $this->asStaff(['orgs.organisations.view', 'orgs.organisations.manage']);

    $this->get(OrganisationResource::getUrl('edit', ['record' => $tree['branch']]))->assertNotFound();
});
