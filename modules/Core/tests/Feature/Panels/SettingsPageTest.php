<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Panels\Admin\Pages\SettingsPage;

it('lists the Core groups, without the brand', function () {
    $this->asStaff(['core.settings.view', 'core.settings.manage']);

    $this->get('/admin/settings/core')->assertOk()
        ->assertSee('Announcement')
        ->assertSee('Security')
        ->assertSee('Announcement text')
        ->assertDontSee('Code for member IDs');
});

it('saves changed values through UpdateSetting and audits each one', function () {
    $this->asStaff(['core.settings.view', 'core.settings.manage']);

    Livewire::test(SettingsPage::class, ['module' => 'core'])
        ->fillForm(['core__announcement__text' => 'Pay day deals start Friday', 'core__announcement__enabled' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(setting('core.announcement.text'))->toBe('Pay day deals start Friday')
        ->and(setting('core.announcement.enabled'))->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'core.setting.updated')->pluck('meta')->pluck('key')->sort()->values()->all())
        ->toBe(['core.announcement.enabled', 'core.announcement.text']);
});

it('shows a field error for an invalid value and saves nothing', function () {
    $this->asStaff(['core.settings.view', 'core.settings.manage', 'core.system.manage']);

    Livewire::test(SettingsPage::class, ['module' => 'core'])
        ->fillForm(['core__announcement__text' => 'Fine', 'core__hosts__admin' => str_repeat('a', 300)])
        ->call('save')
        ->assertHasFormErrors(['core__hosts__admin']);

    expect(setting('core.announcement.text'))->toBeNull();
});

it('keeps a saved secret when its field is left empty', function () {
    app(UpdateSetting::class)->handle('system', 'core.maintenance.secret', 'old-secret');
    $this->asStaff(['core.settings.view', 'core.settings.manage', 'core.system.manage']);

    Livewire::test(SettingsPage::class, ['module' => 'core'])
        ->assertFormSet(['core__maintenance__secret' => null])
        ->fillForm(['core__maintenance__secret' => '', 'core__announcement__text' => 'Hi'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(setting('core.maintenance.secret'))->toBe('old-secret');
});

it('gives 403 to staff without core.settings.view', function () {
    $this->asStaff(['core.settings.manage']);

    $this->get('/admin/settings/core')->assertForbidden();
});

it('lets a field be saved only with its own permission', function () {
    $this->asStaff(['core.settings.view', 'core.settings.manage']);

    Livewire::test(SettingsPage::class, ['module' => 'core'])
        ->assertFormFieldDisabled('core__hosts__admin')
        ->fillForm(['core__announcement__text' => 'Hi'])
        ->call('save');

    expect(setting('core.hosts.admin'))->toBeNull();
});

it('converts money and percent without floats', function () {
    expect(Modules\Core\Panels\SettingsFormBuilder::toMinorUnits('1,250.5'))->toBe(125050)
        ->and(Modules\Core\Panels\SettingsFormBuilder::toMinorUnits('12'))->toBe(1200)
        ->and(Modules\Core\Panels\SettingsFormBuilder::toMinorUnits('1.234'))->toBe('1.234')
        ->and(Modules\Core\Panels\SettingsFormBuilder::fromMinorUnits(125005))->toBe('1250.05');
});
