<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\CreateOrganisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\EditOrganisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\ListOrganisations;

it('needs orgs.organisations.view to list', function () {
    $this->asStaff(['core.settings.view']);
    $this->get(OrganisationResource::getUrl('index'))->assertForbidden();
});

it('lists the tree in path order with types, states and statuses', function () {
    $tree = $this->organisationTree();
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all']);

    $this->get(OrganisationResource::getUrl('index'))->assertOk()
        ->assertSee('data-help="orgs.admin.organisations"', false)
        ->assertSeeInOrder([$tree['union']->name, $tree['council']->name, $tree['branch']->name])
        ->assertSee('State council')
        ->assertSee('Lagos')
        ->assertSee('Active')
        ->assertDontSee('New organisation');
});

it('creates an organisation through the form with native selects', function () {
    $tree = $this->organisationTree();
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'orgs.organisations.manage']);

    $this->get(OrganisationResource::getUrl('create'))->assertOk()
        ->assertSee('<select', false)
        ->assertSee('Federal Capital Territory');

    Livewire::test(CreateOrganisation::class)
        ->fillForm(['type' => 'branch', 'parent_id' => $tree['council']->id, 'name' => 'Yaba Branch', 'state' => 'LA', 'lga' => 'Yaba'])
        ->call('create')
        ->assertHasNoFormErrors();

    $branch = Organisation::query()->where('name', 'Yaba Branch')->sole();
    expect($branch->parent_id)->toBe($tree['council']->id)
        ->and($branch->type)->toBe(OrganisationType::Branch)
        ->and($branch->slug)->toBe('yaba-branch')
        ->and($branch->path)->toBe($tree['council']->path.$branch->id.'/')
        ->and(AuditEntry::query()->where('action', 'orgs.organisation.created')->where('subject_id', (string) $branch->id)->exists())->toBeTrue();
});

it('offers only parents that can hold the chosen type', function () {
    $tree = $this->organisationTree();
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'orgs.organisations.manage']);

    $options = OrganisationResource::parentOptions(OrganisationType::Branch);
    expect(array_keys($options))->toContain($tree['union']->id, $tree['council']->id)
        ->not->toContain($tree['federation']->id, $tree['branch']->id);
});

it('shows a field error for a parent that cannot hold the type', function () {
    $tree = $this->organisationTree();
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'orgs.organisations.manage']);

    Livewire::test(CreateOrganisation::class)
        ->fillForm(['type' => 'union', 'parent_id' => $tree['branch']->id, 'name' => 'Bad Union'])
        ->call('create')
        ->assertHasFormErrors(['parent_id']);

    expect(Organisation::query()->where('name', 'Bad Union')->exists())->toBeFalse();
});

it('edits the name but shows type and parent read-only', function () {
    $tree = $this->organisationTree();
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'orgs.organisations.manage']);

    Livewire::test(EditOrganisation::class, ['record' => $tree['branch']->ulid])
        ->assertFormFieldDisabled('type')
        ->assertFormFieldDisabled('parent_id')
        ->fillForm(['name' => 'Surulere Branch'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tree['branch']->refresh()->name)->toBe('Surulere Branch')
        ->and(AuditEntry::query()->where('action', 'orgs.organisation.updated')->exists())->toBeTrue();
});

it('keeps attributes the edit form does not show out of the page snapshot', function () {
    $tree = $this->organisationTree();
    $tree['union']->forceFill(['agreement_signed_name' => 'Probe Signer Adaeze', 'revenue_share_bps' => 1234])->save();
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'orgs.organisations.manage']);

    $this->get(OrganisationResource::getUrl('edit', ['record' => $tree['union']]))->assertOk()
        ->assertSee($tree['union']->name)
        ->assertDontSee('Probe Signer Adaeze')
        ->assertDontSee('revenue_share_bps');
    expect(array_keys(Livewire::test(EditOrganisation::class, ['record' => $tree['union']->ulid])->get('data')))
        ->toEqualCanonicalizing(['type', 'parent_id', 'name', 'short_name', 'slug', 'state', 'lga']);
});

it('asks for a reason to suspend, then audits it', function () {
    $tree = $this->organisationTree();
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'orgs.organisations.manage']);

    Livewire::test(ListOrganisations::class)
        ->callAction(TestAction::make('suspend')->table($tree['union']), data: ['reason' => ''])
        ->assertHasActionErrors(['reason' => 'required']);
    expect($tree['union']->refresh()->status)->toBe(OrganisationStatus::Active);

    Livewire::test(ListOrganisations::class)
        ->mountAction(TestAction::make('suspend')->table($tree['union']))
        ->assertMountedActionModalSee('Union admins and members of '.$tree['union']->name.' and every branch under it lose access to the union portal.')
        ->fillForm(['reason' => 'Unpaid dues'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($tree['union']->refresh()->status)->toBe(OrganisationStatus::Suspended)
        ->and(AuditEntry::query()->where('action', 'orgs.organisation.status_changed')->sole()->meta['reason'])->toBe('Unpaid dues');

    Livewire::test(ListOrganisations::class)
        ->callAction(TestAction::make('reactivate')->table($tree['union']), data: ['reason' => 'Dues paid'])
        ->assertHasNoActionErrors();
    expect($tree['union']->refresh()->status)->toBe(OrganisationStatus::Active);
});

it('runs fewer than 10 queries to list 30 organisations', function () {
    $union = Organisation::factory()->create(['type' => OrganisationType::Union]);
    Organisation::factory()->count(29)->create(['type' => OrganisationType::Branch, 'parent_id' => $union->id]);
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'orgs.organisations.manage']);
    $this->get(OrganisationResource::getUrl('index'))->assertOk();

    $this->assertQueryCountBelow(10, fn () => $this->get(OrganisationResource::getUrl('index'))->assertOk());
});

it('opens the settings page of an organisation, with its help key', function () {
    $tree = $this->organisationTree();
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all']);

    // No real setting allows an organisation level until M3: the page shows its empty state.
    $this->get(OrganisationResource::getUrl('settings', ['record' => $tree['branch']]))->assertOk()
        ->assertSee('data-help="orgs.admin.organisation_settings"', false)
        ->assertSee('Settings for LASUTH Branch')
        ->assertSee('No settings can be set for a branch yet.');
});

it('shows field errors for a missing parent and a name already used there', function () {
    $tree = $this->organisationTree();
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'orgs.organisations.manage']);

    Livewire::test(CreateOrganisation::class)
        ->fillForm(['type' => 'council', 'name' => 'Orphan Council'])
        ->call('create')
        ->assertHasFormErrors(['parent_id' => 'required']);

    Livewire::test(CreateOrganisation::class)
        ->fillForm(['type' => 'branch', 'parent_id' => $tree['council']->id, 'name' => 'LASUTH Branch'])
        ->call('create')
        ->assertHasFormErrors(['name']);
});
