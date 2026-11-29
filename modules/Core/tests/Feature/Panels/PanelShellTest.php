<?php

declare(strict_types=1);

use App\Support\Modules\ModuleRegistry;
use Filament\Facades\Filament;

it('marks each admin screen with its help key', function (string $path, string $key) {
    $this->asStaff(['core.settings.view', 'core.settings.manage', 'core.brand.manage', 'core.modules.manage', 'core.flags.manage',
        'core.maintenance.manage', 'core.audit.view', 'identity.staff.view', 'identity.roles.manage']);

    $this->get($path)->assertOk()->assertSee('data-help="'.$key.'"', false);
})->with([
    ['/admin', 'core.admin.dashboard'],
    ['/admin/brand', 'core.admin.brand'],
    ['/admin/settings/core', 'core.admin.settings'],
    ['/admin/modules', 'core.admin.modules'],
    ['/admin/feature-flags', 'core.admin.flags'],
    ['/admin/maintenance', 'core.admin.maintenance'],
    ['/admin/audit-log', 'core.admin.audit'],
    ['/admin/staff', 'identity.admin.staff'],
    ['/admin/roles', 'identity.admin.roles'],
]);

it('marks the sign-in page with its help key', function () {
    $this->get('/admin/login')->assertOk()->assertSee('data-help="identity.signin.form"', false);
});

it('registers only what the module manifests declare', function () {
    $declared = [];
    foreach (app(ModuleRegistry::class)->enabled() as $manifest) {
        $declared = [...$declared, ...($manifest->panels['admin'] ?? [])];
    }
    $panel = Filament::getPanel('admin');
    $registered = [...$panel->getResources(), ...$panel->getPages()];

    sort($declared);
    sort($registered);
    expect($registered)->toBe($declared);
});

it('shows only the pages a user may open in the navigation', function () {
    $this->asStaff(['core.audit.view']);

    $this->get('/admin')->assertOk()
        ->assertSee('Audit log')
        ->assertDontSee('Feature flags')
        ->assertDontSee('Maintenance');
});

it('registers only what the module manifests declare in the union panel', function () {
    $declared = [];
    foreach (app(ModuleRegistry::class)->enabled() as $manifest) {
        $declared = [...$declared, ...($manifest->panels['union'] ?? [])];
    }
    $panel = Filament::getPanel('union');
    $registered = [...$panel->getResources(), ...$panel->getPages()];

    sort($declared);
    sort($registered);
    expect($registered)->toBe($declared)->not->toBeEmpty()
        ->and($panel->hasDatabaseNotifications())->toBeFalse();
});
