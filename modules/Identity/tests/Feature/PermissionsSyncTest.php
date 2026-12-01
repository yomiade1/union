<?php

declare(strict_types=1);

use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('creates every permission the manifests declare', function () {
    $this->artisan('permissions:sync')->assertSuccessful();

    $names = Permission::query()->pluck('name')->all();

    expect($names)->toContain('core.admin.access', 'core.settings.manage', 'core.maintenance.manage', 'identity.staff.manage', 'identity.roles.manage')
        ->and(Permission::query()->where('guard_name', '!=', 'web')->count())->toBe(0);
});

it('gives the Owner role every permission', function () {
    $this->artisan('permissions:sync')->assertSuccessful();

    $owner = Role::findByName(Roles::OWNER, 'web');

    expect($owner->permissions()->count())->toBe(Permission::query()->count())
        ->and($owner->permissions()->count())->toBeGreaterThan(10);
});

it('can run again without changing anything', function () {
    $this->artisan('permissions:sync')->assertSuccessful();
    $permissions = Permission::query()->count();
    $roles = Role::query()->count();

    $this->artisan('permissions:sync')->assertSuccessful();

    expect(Permission::query()->count())->toBe($permissions)
        ->and(Role::query()->count())->toBe($roles)
        ->and(Role::query()->where('name', Roles::OWNER)->count())->toBe(1);
});

it('lists permissions no manifest declares and keeps them', function () {
    Permission::query()->create(['name' => 'legacy.thing.do', 'guard_name' => 'web']);

    $this->artisan('permissions:sync')
        ->expectsOutputToContain('legacy.thing.do')
        ->assertSuccessful();

    expect(Permission::query()->where('name', 'legacy.thing.do')->exists())->toBeTrue();
});

it('runs as part of platform:sync', function () {
    $this->artisan('platform:sync')->assertSuccessful();

    expect(Permission::query()->where('name', 'core.admin.access')->exists())->toBeTrue()
        ->and(Role::query()->where('name', Roles::OWNER)->exists())->toBeTrue();
});

it('seeds the default roles', function () {
    $this->seed(Database\Seeders\RolesSeeder::class);

    $admin = Role::findByName('Admin', 'web');
    $compliance = Role::findByName('Compliance', 'web');

    expect($admin->hasPermissionTo('core.settings.manage'))->toBeTrue()
        ->and($admin->hasPermissionTo('identity.roles.manage'))->toBeFalse()
        ->and($admin->hasPermissionTo('core.system.manage'))->toBeFalse()
        ->and($admin->hasPermissionTo('core.modules.manage'))->toBeFalse()
        // S3.02 adds members.data_requests.manage to Compliance (M3 plan, names table); S4.03 adds partners.checks.view.
        ->and($compliance->permissions->pluck('name')->sort()->values()->all())->toBe(['core.admin.access', 'core.audit.view', 'members.data_requests.manage', 'partners.checks.view'])
        // S4.03 adds the platform role Partner manager (M4 plan, names table).
        ->and(Role::query()->where('context', 'platform')->pluck('name')->sort()->values()->all())
        ->toBe(['Admin', 'Compliance', 'Content editor', 'Finance', 'Owner', 'Partner manager', 'Support advisor', 'Support lead'])
        // S2.09: the organisation roles (ADR-028).
        ->and(Role::query()->where('context', 'organisation')->pluck('name')->sort()->values()->all())
        ->toBe(['Branch admin', 'Union admin']);
});
