<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditAction;
use Modules\Identity\Models\User;
use PDOException;

/**
 * All known modules in dependency order, and which of them are enabled.
 * Enabled state lives in the modules table; manifests come from the loader.
 */
final class ModuleRegistry
{
    /** @var array<string, ModuleManifest>|null */
    private ?array $sorted = null;

    /** @var array<string, bool>|false|null null: not read yet, false: no modules table */
    private array|false|null $state = null;

    public function __construct(
        private readonly ModuleLoader $loader,
        private readonly ConnectionResolverInterface $db,
        private readonly ?Audit $audit = null,
    ) {}

    /**
     * Every module, sorted so that a module comes after the modules it requires.
     *
     * @return array<string, ModuleManifest>
     */
    public function all(): array
    {
        return $this->sorted ??= $this->sort($this->loader->load());
    }

    /**
     * Modules switched on in the modules table, plus every module that cannot be
     * disabled. Before the modules table exists (fresh install), every module.
     *
     * @return array<string, ModuleManifest>
     */
    public function enabled(): array
    {
        return array_filter($this->all(), fn (ModuleManifest $manifest): bool => $this->isEnabled($manifest->name));
    }

    public function isEnabled(string $name): bool
    {
        $manifest = $this->get($name);
        if (! $manifest->canDisable) {
            return true;
        }

        $state = $this->state();

        return $state === false || ($state[$name] ?? true);
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->all());
    }

    public function get(string $name): ModuleManifest
    {
        return $this->all()[$name] ?? throw new InvalidArgumentException("Unknown module [{$name}].");
    }

    public function enable(string $name, User $actor): void
    {
        $this->toggle($this->get($name), true, $actor);
    }

    /**
     * @throws ModuleInUse when the module cannot be disabled or an enabled module requires it
     */
    public function disable(string $name, User $actor): void
    {
        $manifest = $this->get($name);
        if (! $manifest->canDisable) {
            throw ModuleInUse::alwaysOn($name);
        }

        $dependents = array_values(array_map(
            fn (ModuleManifest $other): string => $other->name,
            array_filter($this->enabled(), fn (ModuleManifest $other): bool => in_array($name, $other->requires, true)),
        ));
        if ($dependents !== []) {
            throw ModuleInUse::requiredBy($name, $dependents);
        }

        $this->toggle($manifest, false, $actor);
    }

    /**
     * Forget the enabled state read from the database, so the next call reads it again.
     */
    public function refresh(): void
    {
        $this->state = null;
    }

    /**
     * Writes the new state and its audit entry in one transaction.
     */
    private function toggle(ModuleManifest $manifest, bool $enabled, User $actor): void
    {
        $was = $this->isEnabled($manifest->name);

        $this->connection()->transaction(function () use ($manifest, $enabled, $actor, $was): void {
            $this->write($manifest, $enabled);

            ($this->audit ?? app(Audit::class))->by($actor)->recordFor(
                $enabled ? AuditAction::MODULE_ENABLED : AuditAction::MODULE_DISABLED,
                'module',
                $manifest->name,
                ['enabled' => $was],
                ['enabled' => $enabled],
            );
        });

        $this->refresh();
    }

    private function write(ModuleManifest $manifest, bool $enabled): void
    {
        $table = $this->connection()->table('modules');
        $now = Carbon::now();

        if ($table->clone()->where('name', $manifest->name)->exists()) {
            $table->where('name', $manifest->name)->update(['enabled' => $enabled, 'updated_at' => $now]);
        } else {
            $table->insert([
                'name' => $manifest->name,
                'enabled' => $enabled,
                'version' => $manifest->version,
                'installed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->refresh();
    }

    /**
     * @return array<string, bool>|false
     */
    private function state(): array|false
    {
        if ($this->state !== null) {
            return $this->state;
        }

        try {
            $connection = $this->connection();
            if (! $connection->getSchemaBuilder()->hasTable('modules')) {
                return $this->state = false;
            }

            $state = [];
            foreach ($connection->table('modules')->get(['name', 'enabled']) as $row) {
                /** @var object{name: string, enabled: bool} $row */
                $state[$row->name] = (bool) $row->enabled;
            }

            return $this->state = $state;
        } catch (QueryException|PDOException) {
            // No database yet (for example during composer install): nothing has been disabled.
            return false;
        }
    }

    private function connection(): Connection
    {
        $connection = $this->db->connection();
        if (! $connection instanceof Connection) {
            throw new LogicException('The module registry needs a database connection that can read the schema.');
        }

        return $connection;
    }

    /**
     * Topological sort. Ties keep name order, so the result is stable.
     *
     * @param  array<string, ModuleManifest>  $manifests
     * @return array<string, ModuleManifest>
     */
    private function sort(array $manifests): array
    {
        ksort($manifests);
        $sorted = [];
        $visiting = [];

        foreach ($manifests as $manifest) {
            $this->visit($manifest, $manifests, $sorted, $visiting, []);
        }

        return $sorted;
    }

    /**
     * @param  array<string, ModuleManifest>  $manifests
     * @param  array<string, ModuleManifest>  $sorted
     * @param  array<string, true>  $visiting
     * @param  list<string>  $chain
     */
    private function visit(ModuleManifest $manifest, array $manifests, array &$sorted, array &$visiting, array $chain): void
    {
        if (array_key_exists($manifest->name, $sorted)) {
            return;
        }

        $chain[] = $manifest->name;
        if (array_key_exists($manifest->name, $visiting)) {
            throw InvalidManifest::cycle($chain);
        }

        $visiting[$manifest->name] = true;
        foreach ($manifest->requires as $required) {
            if (! array_key_exists($required, $manifests)) {
                throw InvalidManifest::missingDependency($manifest->path, $required);
            }
            $this->visit($manifests[$required], $manifests, $sorted, $visiting, $chain);
        }
        unset($visiting[$manifest->name]);

        $sorted[$manifest->name] = $manifest;
    }
}
