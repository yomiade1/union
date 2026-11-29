<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The default platform roles (docs/SECURITY.md §3). Owner is kept in step by
 * permissions:sync. Later modules add their permissions to these roles in their
 * own seeders. Safe to run again: existing roles get these permissions added.
 */
final class RolesSeeder extends Seeder
{
    /** Permissions an Admin does not get. */
    private const array NOT_FOR_ADMIN = ['identity.roles.manage', 'core.system.manage', 'core.modules.manage'];

    /** @var array<string, list<string>> */
    private const array ROLES = [
        'Content editor' => ['core.admin.access', 'core.translations.manage', 'core.ui.view'],
        'Support lead' => ['core.admin.access'],
        'Support advisor' => ['core.admin.access'],
        'Finance' => ['core.admin.access'],
        'Compliance' => ['core.admin.access', 'core.audit.view'],
    ];

    public function run(): void
    {
        Artisan::call('permissions:sync');

        $all = Permission::query()->where('guard_name', Roles::GUARD)->pluck('name')->all();

        $this->role('Admin')->givePermissionTo(array_values(array_diff($all, self::NOT_FOR_ADMIN)));

        foreach (self::ROLES as $name => $permissions) {
            $this->role($name)->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function role(string $name): Role
    {
        /** @var Role */
        return Role::findOrCreate($name, Roles::GUARD);
    }
}
