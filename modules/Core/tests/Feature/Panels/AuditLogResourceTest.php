<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Panels\Admin\Resources\AuditLogResource;

it('shows the log only with core.audit.view', function () {
    app(UpdateSetting::class)->handle('system', 'core.announcement.text', 'Hi');

    $this->asStaff(['core.settings.view']);
    $this->get('/admin/audit-log')->assertForbidden();

    $this->asStaff(['core.audit.view']);
    $this->get('/admin/audit-log')->assertOk()->assertSee('core.setting.updated');
});

it('shows an entry by its ulid with the before and after values', function () {
    app(UpdateSetting::class)->handle('system', 'core.announcement.text', 'Hi');
    $entry = AuditEntry::query()->where('action', 'core.setting.updated')->sole();
    $this->asStaff(['core.audit.view']);

    $this->get('/admin/audit-log/'.$entry->ulid)->assertOk()->assertSee('fi-audit-diff', false)->assertSee('&quot;Hi&quot;', false);
    $this->get('/admin/audit-log/'.$entry->id)->assertNotFound();
});

it('has no create, edit or delete routes', function () {
    expect(array_keys(AuditLogResource::getPages()))->toBe(['index', 'view'])
        ->and(Route::has('filament.admin.resources.audit-log.create'))->toBeFalse()
        ->and(Route::has('filament.admin.resources.audit-log.edit'))->toBeFalse()
        ->and(collect(Route::getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'audit-log') && array_diff($route->methods(), ['GET', 'HEAD']) !== [])->count())->toBe(0);
});
