<?php

declare(strict_types=1);

use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\Artisan;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Support\PermissionLabels;
use Modules\Orgs\Support\OrgAccess;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

const MEMBERS_PERMISSIONS = [
    'members.settings.manage', 'members.data_requests.manage',
    'members.members.view', 'members.approvals.manage', 'members.lists.manage',
];

/**
 * @return list<string>
 */
function roleMembersPermissions(string $role): array
{
    return Role::findByName($role, 'web')->permissions->pluck('name')
        ->filter(fn (string $name): bool => str_starts_with($name, 'members.'))->sort()->values()->all();
}

it('syncs the members permissions', function () {
    Artisan::call('permissions:sync');

    expect(Permission::query()->where('name', 'like', 'members.%')->pluck('name')->sort()->values()->all())
        ->toBe(collect(MEMBERS_PERMISSIONS)->sort()->values()->all());
});

it('gives Union admin, Branch admin and Compliance their members permissions', function () {
    $this->seed(RolesSeeder::class);

    expect(roleMembersPermissions('Union admin'))->toBe(['members.approvals.manage', 'members.lists.manage', 'members.members.view', 'members.settings.manage'])
        ->and(roleMembersPermissions('Branch admin'))->toBe(['members.approvals.manage', 'members.members.view'])
        ->and(roleMembersPermissions('Compliance'))->toBe(['members.data_requests.manage'])
        ->and(roleMembersPermissions('Owner'))->toBe(collect(MEMBERS_PERMISSIONS)->sort()->values()->all());
});

it('changes nothing when seeded twice', function () {
    $this->seed(RolesSeeder::class);
    $before = Role::query()->with('permissions')->orderBy('name')->get()
        ->mapWithKeys(fn (Role $role): array => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])->all();

    $this->seed(RolesSeeder::class);
    $after = Role::query()->with('permissions')->orderBy('name')->get()
        ->mapWithKeys(fn (Role $role): array => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])->all();

    expect($after)->toBe($before)->and(Role::query()->count())->toBe(count($before));
});

it('lets organisation roles hold the four organisation permissions, not the platform ones', function () {
    $allowed = app(PermissionLabels::class)->allowed(RoleContext::Organisation);
    $tree = $this->organisationTree();
    $user = $this->orgUser($tree['union'], ['members.members.view', 'members.approvals.manage', 'members.lists.manage', 'members.settings.manage']);

    expect($allowed)->toContain('members.members.view', 'members.approvals.manage', 'members.lists.manage', 'members.settings.manage')
        ->not->toContain('members.data_requests.manage');
    foreach (['members.members.view', 'members.approvals.manage', 'members.lists.manage', 'members.settings.manage'] as $permission) {
        expect(OrgAccess::allows($user, $permission, $tree['branch']))->toBeTrue()
            ->and(OrgAccess::allows($user, $permission, $tree['other_branch']))->toBeFalse()
            ->and(app(PermissionLabels::class)->label($permission))->not->toBe($permission);
    }
});
