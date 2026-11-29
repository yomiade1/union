<?php

declare(strict_types=1);

use Database\Seeders\RolesSeeder;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Panels\Admin\Resources\RoleResource;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\CreateRole;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\EditRole;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesSeeder::class);
});

it('creates a role with permissions from the matrix and audits it', function () {
    $this->asStaff(['identity.roles.manage', 'core.audit.view']);
    $this->reauthenticated();

    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'Auditor', 'permissions_core' => ['core.admin.access', 'core.audit.view']])
        ->assertSee('Can use the admin panel and see the audit log.')
        ->call('create')
        ->assertHasNoFormErrors();

    $role = Role::findByName('Auditor', 'web');
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['core.admin.access', 'core.audit.view']);

    $entry = AuditEntry::query()->where('action', 'identity.role.created')->sole();
    expect($entry->after['permissions'])->toBe(['core.admin.access', 'core.audit.view']);
});

it('changes a role and audits before and after', function () {
    $this->asStaff(['identity.roles.manage', 'core.audit.view', 'core.translations.manage']);
    $this->reauthenticated();
    $role = Role::findByName('Content editor', 'web');

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->fillForm(['permissions_core' => ['core.admin.access', 'core.audit.view']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->refresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['core.admin.access', 'core.audit.view']);
    $entry = AuditEntry::query()->where('action', 'identity.role.updated')->sole();
    expect($entry->before['permissions'])->toContain('core.translations.manage');
});

it('keeps the Owner role locked', function () {
    $this->asStaff(['identity.roles.manage']);
    $owner = Role::findByName('Owner', 'web');

    $this->get(RoleResource::getUrl('edit', ['record' => $owner]))->assertForbidden();
    $this->get(RoleResource::getUrl('index'))->assertOk()->assertSee('Can do everything.');
});

it('needs the password again before saving', function () {
    $this->asStaff(['identity.roles.manage', 'core.audit.view']);

    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'Auditor', 'permissions_core' => ['core.audit.view'], 'reauth_password' => 'not my password'])
        ->call('create')
        ->assertNotified();
    expect(Role::query()->where('name', 'Auditor')->exists())->toBeFalse();

    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'Auditor', 'permissions_core' => ['core.audit.view'], 'reauth_password' => 'password'])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(Role::query()->where('name', 'Auditor')->exists())->toBeTrue();
});

it('needs identity.roles.manage', function () {
    $this->asStaff(['identity.staff.manage']);

    $this->get(RoleResource::getUrl('index'))->assertForbidden();
});
