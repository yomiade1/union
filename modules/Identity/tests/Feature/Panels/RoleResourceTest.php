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
    // Content editor holds two deal permissions since M5 S5.10: the editor holds them too, and the form clears them.
    $this->asStaff(['identity.roles.manage', 'core.audit.view', 'core.translations.manage', 'offers.reviews.moderate', 'offers.featured.manage']);
    $this->reauthenticated();
    $role = Role::findByName('Content editor', 'web');

    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->fillForm(['permissions_core' => ['core.admin.access', 'core.audit.view'], 'permissions_deals' => []])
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

it('lists only union permissions in the matrix of an organisation role', function () {
    $this->asStaff(['identity.roles.manage']);

    Livewire::test(CreateRole::class)
        ->fillForm(['context' => 'organisation'])
        ->assertSee('use the union portal')
        ->assertDontSee('see the audit log')
        ->assertFormFieldHidden('permissions_core');

    $role = Role::findByName('Union admin', 'web');
    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->assertFormSet(['context' => 'organisation'])
        ->assertFormFieldDisabled('context')
        ->assertDontSee('see the audit log');
});

it('creates an organisation role and refuses any other permission on it', function () {
    $user = $this->asStaff(['identity.roles.manage', 'core.audit.view', 'orgs.portal.access', 'orgs.dashboard.view']);
    $this->reauthenticated();

    Livewire::test(CreateRole::class)
        ->fillForm(['name' => 'Branch viewer', 'context' => 'organisation', 'permissions_unions_and_branches' => ['orgs.portal.access', 'orgs.dashboard.view']])
        ->call('create')
        ->assertHasNoFormErrors();
    $role = Role::findByName('Branch viewer', 'web');
    expect($role->getAttribute('context'))->toBe('organisation');

    expect(fn () => app(Modules\Identity\Actions\SaveRole::class)->handle($user, $role, 'Branch viewer', ['orgs.portal.access', 'core.audit.view']))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect(fn () => app(Modules\Identity\Actions\SaveRole::class)->handle($user, null, 'Sneaky', ['core.audit.view'], Modules\Identity\Enums\RoleContext::Organisation))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect($role->refresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['orgs.dashboard.view', 'orgs.portal.access']);
});

it('offers only platform roles to staff', function () {
    $options = Modules\Identity\Panels\Admin\Resources\StaffResource::roleOptions();

    expect($options)->toHaveKeys(['Owner', 'Admin', 'Finance'])
        ->not->toHaveKey('Union admin')
        ->not->toHaveKey('Branch admin');
});
