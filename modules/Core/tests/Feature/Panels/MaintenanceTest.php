<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Panels\Admin\Pages\MaintenancePage;

beforeEach(function () {
    // The cache driver as in production, on a store private to this test process.
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
});

it('answers guests with 503, keeps the operator in, and comes back when turned off', function () {
    $operator = $this->asStaff(['core.maintenance.manage']);

    $page = Livewire::test(MaintenancePage::class)->call('enableMaintenance');
    $secret = setting('core.maintenance.secret');

    expect(app()->isDownForMaintenance())->toBeTrue()
        ->and($secret)->toBeString()
        ->and(cookie()->hasQueued('laravel_maintenance'))->toBeTrue();

    auth()->logout();
    $this->get('/')->assertStatus(503);
    $this->get('/admin/login')->assertStatus(503);

    $this->withUnencryptedCookie('laravel_maintenance', MaintenanceModeBypassCookie::create($secret)->getValue())
        ->actingAs($operator)
        ->get('/admin/maintenance')
        ->assertOk();

    $this->actingAs($operator);
    Livewire::test(MaintenancePage::class)->call('disableMaintenance');

    expect(app()->isDownForMaintenance())->toBeFalse();
    $this->get('/')->assertOk();
    expect(AuditEntry::query()->whereIn('action', ['core.maintenance.enabled', 'core.maintenance.disabled'])->count())->toBe(2);
});

it('needs core.maintenance.manage', function () {
    $this->asStaff(['core.settings.manage']);

    $this->get('/admin/maintenance')->assertForbidden();
});
