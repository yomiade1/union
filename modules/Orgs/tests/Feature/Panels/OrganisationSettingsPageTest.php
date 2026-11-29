<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages\OrganisationSettings;

beforeEach(function () {
    $this->useSettingsModules('org-settings');
    $this->tree = $this->organisationTree();
});

// The fixture settings replace every real one, so the panel layout (which reads
// core.* settings) is not rendered here: these tests drive the page component.
it('needs orgs.organisations.view', function () {
    $this->asStaff(['core.settings.manage']);

    Livewire::test(OrganisationSettings::class, ['record' => $this->tree['branch']->ulid])->assertForbidden();
});

it('shows where each value comes from', function () {
    app(UpdateSetting::class)->handle('system', 'demo.limit', 8, $this->tree['union']);
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'core.settings.manage']);

    Livewire::test(OrganisationSettings::class, ['record' => $this->tree['branch']->ulid])
        ->assertSee('Inherited from '.$this->tree['union']->name)
        ->assertSee('Lock for the levels below')
        ->assertDontSee('demo.council_only')
        ->assertDontSee('demo.platform_only');
    Livewire::test(OrganisationSettings::class, ['record' => $this->tree['union']->ulid])
        ->assertSee('Set here');
    Livewire::test(OrganisationSettings::class, ['record' => $this->tree['council']->ulid])
        ->assertSee('demo.council_only')
        ->assertSee('Using the default');
});

it('saves a value at the organisation', function () {
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'core.settings.manage']);

    Livewire::test(OrganisationSettings::class, ['record' => $this->tree['branch']->ulid])
        ->assertFormSet(['demo__limit' => 5])
        ->fillForm(['demo__limit' => 14])
        ->call('save')
        ->assertHasNoFormErrors();

    $row = DB::table('settings')->where('key', 'demo.limit')->sole();
    expect($row->scope_type)->toBe('branch')
        ->and($row->scope_id)->toBe($this->tree['branch']->id)
        ->and(setting('demo.limit', $this->tree['branch']))->toBe(14)
        ->and(setting('demo.limit', $this->tree['council']))->toBe(5)
        ->and(setting('demo.limit'))->toBe(5);
});

it('locks a value for the levels below with the checkbox', function () {
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'core.settings.manage']);
    app(UpdateSetting::class)->handle('system', 'demo.limit', 20, $this->tree['branch']);

    Livewire::test(OrganisationSettings::class, ['record' => $this->tree['union']->ulid])
        ->fillForm(['demo__limit' => 7, 'locks' => ['demo__limit' => true]])
        ->call('save')
        ->assertHasNoFormErrors();

    $row = DB::table('settings')->where('key', 'demo.limit')->where('scope_type', 'union')->sole();
    expect((bool) $row->locked)->toBeTrue()
        ->and(setting('demo.limit', $this->tree['branch']))->toBe(7);
});

it('disables a field locked above and says by whom', function () {
    app(UpdateSetting::class)->handle('system', 'demo.limit', 7, $this->tree['union'], lock: true);
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'core.settings.manage']);

    Livewire::test(OrganisationSettings::class, ['record' => $this->tree['branch']->ulid])
        ->assertFormFieldDisabled('demo__limit')
        ->assertSee('Locked by '.$this->tree['union']->name.'. Levels below cannot change it.')
        ->fillForm(['demo__limit' => 9])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(setting('demo.limit', $this->tree['branch']))->toBe(7)
        ->and(DB::table('settings')->where('scope_type', 'branch')->exists())->toBeFalse();
});

it('shows an empty state for a type with no settings', function () {
    $this->asStaff(['orgs.organisations.view', 'orgs.scope.all', 'core.settings.manage']);

    Livewire::test(OrganisationSettings::class, ['record' => $this->tree['federation']->ulid])
        ->assertSee('No settings can be set for a federation yet.');
});
