<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Panels\Union\Pages\SettingsPage;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

function unionSettingsUrl(Organisation $org): string
{
    return SettingsPage::getUrl(panel: 'union', tenant: $org);
}

it('shows a union admin the settings their role allows, with where each comes from', function () {
    app(UpdateSetting::class)->handle('system', 'members.matching.surname', 'close');
    $this->asUnionAdmin($this->tree['union'], ['members.settings.manage']);

    $this->get(unionSettingsUrl($this->tree['union']))->assertOk()
        ->assertSee('<h1', false)
        ->assertSee('data-help="orgs.union.settings"', false)
        ->assertSee('Matching people to your member list')
        ->assertSee('Approve people at once when they match your member list')
        ->assertSee('How closely the surname must match')
        ->assertSee('Inherited from the platform')
        ->assertSee('Using the default')
        ->assertSee('Lock for the levels below')
        // Platform-only definitions and other permissions' settings are not listed.
        ->assertDontSee('Times a person may try to prove membership in a day')
        ->assertDontSee('Most rows in a member list')
        ->assertDontSee('How close a search must be to a union name');
});

it('saves a value at the union, audited, and a branch reads it', function () {
    $user = $this->asUnionAdmin($this->tree['union'], ['members.settings.manage']);

    Livewire::test(SettingsPage::class)
        ->assertFormSet(['members__matching__on_mismatch' => 'review'])
        ->fillForm(['members__matching__on_mismatch' => 'reject'])
        ->call('save')
        ->assertHasNoFormErrors();

    $row = DB::table('settings')->where('key', 'members.matching.on_mismatch')->sole();
    expect($row->scope_type)->toBe('union')
        ->and((int) $row->scope_id)->toBe($this->tree['union']->id)
        ->and(setting('members.matching.on_mismatch', $this->tree['branch']))->toBe('reject')
        ->and(setting('members.matching.on_mismatch', $this->tree['other_branch']))->toBe('review');

    $entry = AuditEntry::query()->where('action', 'core.setting.updated')->sole();
    expect($entry->actor_id)->toBe($user->id)
        ->and($entry->meta['key'])->toBe('members.matching.on_mismatch')
        ->and($entry->meta['scope_type'])->toBe('union');
});

it('locks a value for the levels below and restores an earlier version from the history', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.settings.manage']);

    $page = Livewire::test(SettingsPage::class)
        ->fillForm(['members__matching__fields' => ['surname', 'first_name']])
        ->call('save')
        ->fillForm(['members__matching__fields' => ['surname', 'branch'], 'locks' => ['members__matching__fields' => true]])
        ->call('save')
        ->assertHasNoFormErrors();

    $row = DB::table('settings')->where('key', 'members.matching.fields')->where('scope_type', 'union')->sole();
    expect((bool) $row->locked)->toBeTrue();

    $history = $page->instance()->settingHistory('members.matching.fields');
    expect($history)->toHaveCount(2);

    $page->call('revertSetting', $history[1]['id']);
    expect(setting('members.matching.fields', $this->tree['branch']))->toBe(['surname', 'first_name']);
});

it('does not show a branch admin without members.settings.manage the page', function () {
    $this->asUnionAdmin($this->tree['branch'], ['members.approvals.manage', 'members.members.view']);

    expect(SettingsPage::canAccess())->toBeFalse();
    $this->get(unionSettingsUrl($this->tree['branch']))->assertForbidden();
});

it('does not open another union\'s tenant', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.settings.manage']);

    $this->get(unionSettingsUrl($this->tree['other_union']))->assertNotFound();
});

it('is last in the union portal nav', function () {
    $this->asUnionAdmin($this->tree['union'], ['members.settings.manage', 'members.lists.manage']);

    $this->get(unionSettingsUrl($this->tree['union']))->assertOk()
        ->assertSeeInOrder(['Overview', 'Member lists', 'Settings']);
});

describe('levels below the union', function () {
    beforeEach(function () {
        // Fixture settings that a council and a branch may set (no real one can yet); the layout is not rendered.
        $this->useSettingsModules('org-settings');
    });

    it('disables a value locked at the union for a branch and offers no lock there', function () {
        app(UpdateSetting::class)->handle('system', 'demo.limit', 7, $this->tree['union'], lock: true);
        $this->asUnionAdmin($this->tree['branch'], ['core.settings.manage']);

        Livewire::test(SettingsPage::class)
            ->assertFormFieldDisabled('demo__limit')
            ->assertSee('Locked by '.$this->tree['union']->name.'. Levels below cannot change it.')
            ->fillForm(['demo__limit' => 9])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(setting('demo.limit', $this->tree['branch']))->toBe(7)
            ->and(DB::table('settings')->where('scope_type', 'branch')->exists())->toBeFalse();
    });

    it('offers the lock at a council but not at a branch', function () {
        $this->asUnionAdmin($this->tree['council'], ['core.settings.manage']);
        Livewire::test(SettingsPage::class)
            ->assertSee('Lock for the levels below')
            ->assertSee('demo.council_only')
            ->assertDontSee('demo.platform_only');

        $this->asUnionAdmin($this->tree['branch'], ['core.settings.manage']);
        Livewire::test(SettingsPage::class)
            ->assertDontSee('Lock for the levels below')
            ->fillForm(['demo__limit' => 12])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(setting('demo.limit', $this->tree['branch']))->toBe(12);
    });

    it('checks the permission at the tenant through the organisation tree', function () {
        // Held at the union, used at the union's branch tenant (the person also belongs to the branch).
        $user = $this->asUnionAdmin($this->tree['union'], ['core.settings.manage']);
        Modules\Orgs\Models\OrgUser::query()->withoutGlobalScopes()->create(['organisation_id' => $this->tree['branch']->id, 'user_id' => $user->id]);
        Filament\Facades\Filament::setTenant($this->tree['branch']);

        expect(SettingsPage::canAccess())->toBeTrue();
        Livewire::test(SettingsPage::class)->fillForm(['demo__limit' => 11])->call('save')->assertHasNoFormErrors();

        expect(setting('demo.limit', $this->tree['branch']))->toBe(11);
    });
});
