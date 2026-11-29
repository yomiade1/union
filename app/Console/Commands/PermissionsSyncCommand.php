<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission the module manifests declare (never deletes one),
 * lists permissions no manifest declares, and gives the Owner role every
 * permission. Safe to run any number of times.
 */
final class PermissionsSyncCommand extends Command
{
    protected $signature = 'permissions:sync';

    protected $description = 'Create permissions declared in module manifests and give the Owner role all of them';

    public function handle(ModuleRegistry $registry, PermissionRegistrar $permissions): int
    {
        $declared = [];
        foreach ($registry->all() as $manifest) {
            foreach ($manifest->permissions as $permission) {
                $declared[$permission] = true;
            }
        }
        $declared = array_keys($declared);

        [$created, $undeclared] = DB::transaction(function () use ($declared): array {
            $existing = Permission::query()->where('guard_name', Roles::GUARD)->pluck('name')->all();
            $missing = array_values(array_diff($declared, $existing));

            foreach ($missing as $name) {
                Permission::query()->create(['name' => $name, 'guard_name' => Roles::GUARD]);
            }

            $owner = Role::query()->whereNull(config('permission.column_names.team_foreign_key'))
                ->where('name', Roles::OWNER)->where('guard_name', Roles::GUARD)->first()
                ?? Role::query()->create(['name' => Roles::OWNER, 'guard_name' => Roles::GUARD]);
            $owner->syncPermissions(Permission::query()->where('guard_name', Roles::GUARD)->get());

            return [$missing, array_values(array_diff($existing, $declared))];
        });

        $permissions->forgetCachedPermissions();

        $this->components->info(sprintf('Permissions synced: %d declared, %d created.', count($declared), count($created)));

        if ($undeclared !== []) {
            sort($undeclared);
            $this->components->warn('Permissions in the database that no manifest declares: '.implode(', ', $undeclared));
        }

        return self::SUCCESS;
    }
}
