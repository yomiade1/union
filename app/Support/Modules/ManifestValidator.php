<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Support\Settings\SettingsSchema;

/**
 * Checks a raw module.php array and turns it into a ModuleManifest.
 * Every failure throws InvalidManifest naming the module path and the bad key.
 */
final class ManifestValidator
{
    private const array KEYS = [
        'name', 'label', 'version', 'requires', 'can_disable', 'providers', 'routes', 'panels',
        'settings', 'permissions', 'org_permissions', 'partner_permissions', 'nav', 'notifications', 'events', 'schedule', 'help_keys',
        'blocks', 'widgets', 'webhook_events', 'custom_field_entities', 'terms',
    ];

    /**
     * web and api load in ModulesServiceProvider; union and partner load inside their panel's
     * tenant group (UnionPanelProvider, PartnerPanelProvider).
     */
    private const array ROUTE_GROUPS = ['web', 'api', 'union', 'partner', 'admin'];

    private const array NAV_FIELDS = ['panel', 'group', 'label', 'icon', 'permission'];

    private const string STUDLY = '/^[A-Z][A-Za-z0-9]*$/';

    private const string SEMVER = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-[0-9A-Za-z.-]+)?(\+[0-9A-Za-z.-]+)?$/';

    private const string PERMISSION = '/^[a-z]+\.[a-z_]+\.[a-z_]+$/';

    private const string HELP_KEY = '/^[a-z]+(\.[a-z_]+)+$/';

    private const string TAXONOMY = '/^[a-z_]+$/';

    private const string TERM_SLUG = '/^[a-z0-9_]+$/';

    private const array TERM_FIELDS = ['slug', 'name', 'sort', 'icon'];

    /**
     * @param  array<mixed>  $raw
     * @param  string  $path  absolute path of the module folder
     */
    public function validate(array $raw, string $path): ModuleManifest
    {
        $path = rtrim($path, '/\\');

        foreach (array_keys($raw) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                throw InvalidManifest::badKey($path, (string) $key, 'unknown key');
            }
        }

        $name = $this->requiredString($raw, 'name', $path);
        if (preg_match(self::STUDLY, $name) !== 1) {
            throw InvalidManifest::badKey($path, 'name', 'must be StudlyCase');
        }
        if ($name !== basename($path)) {
            throw InvalidManifest::badKey($path, 'name', 'must equal the folder name ['.basename($path).']');
        }
        $key = strtolower($name);

        $version = $this->requiredString($raw, 'version', $path);
        if (preg_match(self::SEMVER, $version) !== 1) {
            throw InvalidManifest::badKey($path, 'version', 'must be a semantic version such as 1.0.0');
        }

        $requires = $this->stringList($raw, 'requires', $path);
        foreach ($requires as $required) {
            if (preg_match(self::STUDLY, $required) !== 1) {
                throw InvalidManifest::badKey($path, 'requires', "[{$required}] is not a module name");
            }
        }

        $canDisable = $raw['can_disable'] ?? true;
        if (! is_bool($canDisable)) {
            throw InvalidManifest::badKey($path, 'can_disable', 'must be true or false');
        }

        $providers = [];
        foreach ($this->stringList($raw, 'providers', $path) as $provider) {
            if (! class_exists($provider)) {
                throw InvalidManifest::badKey($path, 'providers', "class [{$provider}] does not exist");
            }
            $providers[] = $provider;
        }

        $routes = $this->stringMap($raw, 'routes', $path);
        foreach ($routes as $group => $file) {
            if (! in_array($group, self::ROUTE_GROUPS, true)) {
                throw InvalidManifest::badKey($path, 'routes', "unknown route group [{$group}]");
            }
            if (! is_file($path.'/'.ltrim($file, '/'))) {
                throw InvalidManifest::badKey($path, 'routes', "file [{$file}] does not exist");
            }
        }

        $settings = $raw['settings'] ?? null;
        if ($settings !== null && (! is_string($settings) || $settings === '')) {
            throw InvalidManifest::badKey($path, 'settings', 'must be a class name');
        }
        if ($settings !== null && ! is_subclass_of($settings, SettingsSchema::class)) {
            throw InvalidManifest::badKey($path, 'settings', "class [{$settings}] must exist and implement ".SettingsSchema::class);
        }

        $permissions = $this->stringList($raw, 'permissions', $path);
        foreach ($permissions as $permission) {
            if (preg_match(self::PERMISSION, $permission) !== 1) {
                throw InvalidManifest::badKey($path, 'permissions', "[{$permission}] must look like module.resource.action");
            }
            if (! str_starts_with($permission, $key.'.')) {
                throw InvalidManifest::badKey($path, 'permissions', "[{$permission}] must start with [{$key}.]");
            }
        }

        $orgPermissions = $this->stringList($raw, 'org_permissions', $path);
        foreach ($orgPermissions as $permission) {
            if (! in_array($permission, $permissions, true)) {
                throw InvalidManifest::badKey($path, 'org_permissions', "[{$permission}] must also be in [permissions]");
            }
        }

        $partnerPermissions = $this->stringList($raw, 'partner_permissions', $path);
        foreach ($partnerPermissions as $permission) {
            if (! in_array($permission, $permissions, true)) {
                throw InvalidManifest::badKey($path, 'partner_permissions', "[{$permission}] must also be in [permissions]");
            }
        }

        $helpKeys = $this->stringList($raw, 'help_keys', $path);
        foreach ($helpKeys as $helpKey) {
            if (preg_match(self::HELP_KEY, $helpKey) !== 1) {
                throw InvalidManifest::badKey($path, 'help_keys', "[{$helpKey}] must look like module.screen.part");
            }
            if (! str_starts_with($helpKey, $key.'.')) {
                throw InvalidManifest::badKey($path, 'help_keys', "[{$helpKey}] must start with [{$key}.]");
            }
        }

        return new ModuleManifest(
            name: $name,
            label: $this->requiredString($raw, 'label', $path),
            version: $version,
            path: $path,
            requires: $requires,
            canDisable: $canDisable,
            providers: $providers,
            routes: $routes,
            panels: $this->listMap($raw, 'panels', $path),
            settings: $settings,
            permissions: $permissions,
            orgPermissions: $orgPermissions,
            partnerPermissions: $partnerPermissions,
            nav: $this->nav($raw, $path),
            notifications: $this->stringList($raw, 'notifications', $path),
            events: $this->events($raw, $path),
            schedule: $this->schedule($raw, $path),
            helpKeys: $helpKeys,
            blocks: $this->stringList($raw, 'blocks', $path),
            widgets: $this->listMap($raw, 'widgets', $path),
            webhookEvents: $this->stringList($raw, 'webhook_events', $path),
            customFieldEntities: $this->stringList($raw, 'custom_field_entities', $path),
            terms: $this->terms($raw, $path),
        );
    }

    /**
     * Default taxonomy terms (S4.01): taxonomy name => list of {slug, name (lang key), sort?, icon?}.
     * A slug appears once per taxonomy; ModuleLoader checks the same across manifests.
     *
     * @param  array<mixed>  $raw
     * @return array<string, list<array{slug: string, name: string, sort: int|null, icon: string|null}>>
     */
    private function terms(array $raw, string $path): array
    {
        $value = $raw['terms'] ?? [];
        if (! is_array($value)) {
            throw InvalidManifest::badKey($path, 'terms', 'must be a map of taxonomy names to lists');
        }

        $terms = [];
        foreach ($value as $taxonomy => $items) {
            if (! is_string($taxonomy) || preg_match(self::TAXONOMY, $taxonomy) !== 1) {
                throw InvalidManifest::badKey($path, 'terms', '['.$taxonomy.'] is not a taxonomy name (a-z and _)');
            }
            if (! is_array($items) || ! array_is_list($items)) {
                throw InvalidManifest::badKey($path, 'terms', "[{$taxonomy}] must be a list");
            }
            $terms[$taxonomy] = [];
            $seen = [];
            foreach ($items as $item) {
                if (! is_array($item) || array_diff(array_keys($item), self::TERM_FIELDS) !== []) {
                    throw InvalidManifest::badKey($path, 'terms', 'each term has only '.implode(', ', self::TERM_FIELDS));
                }
                $slug = $item['slug'] ?? null;
                $name = $item['name'] ?? null;
                $sort = $item['sort'] ?? null;
                $icon = $item['icon'] ?? null;
                if (! is_string($slug) || preg_match(self::TERM_SLUG, $slug) !== 1) {
                    throw InvalidManifest::badKey($path, 'terms', "each term in [{$taxonomy}] needs a slug of a-z, 0-9 and _");
                }
                if (! is_string($name) || $name === '') {
                    throw InvalidManifest::badKey($path, 'terms', "term [{$taxonomy}.{$slug}] needs a [name] lang key");
                }
                if ($sort !== null && ! is_int($sort)) {
                    throw InvalidManifest::badKey($path, 'terms', "term [{$taxonomy}.{$slug}] has a [sort] that is not a whole number");
                }
                if ($icon !== null && (! is_string($icon) || $icon === '')) {
                    throw InvalidManifest::badKey($path, 'terms', "term [{$taxonomy}.{$slug}] has an [icon] that is not a name");
                }
                if (array_key_exists($slug, $seen)) {
                    throw InvalidManifest::badKey($path, 'terms', "term [{$taxonomy}.{$slug}] is declared twice");
                }
                $seen[$slug] = true;
                $terms[$taxonomy][] = ['slug' => $slug, 'name' => $name, 'sort' => $sort, 'icon' => $icon];
            }
        }

        return $terms;
    }

    /**
     * @param  array<mixed>  $raw
     */
    private function requiredString(array $raw, string $key, string $path): string
    {
        $value = $raw[$key] ?? null;
        if (! is_string($value) || $value === '') {
            throw InvalidManifest::badKey($path, $key, 'is required and must be a string');
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $raw
     * @return list<string>
     */
    private function stringList(array $raw, string $key, string $path): array
    {
        return $this->asStringList($raw[$key] ?? [], $key, $path);
    }

    /**
     * @return list<string>
     */
    private function asStringList(mixed $value, string $key, string $path): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw InvalidManifest::badKey($path, $key, 'must be a list');
        }

        $strings = [];
        foreach ($value as $item) {
            if (! is_string($item) || $item === '') {
                throw InvalidManifest::badKey($path, $key, 'must hold only non-empty strings');
            }
            $strings[] = $item;
        }

        return $strings;
    }

    /**
     * @param  array<mixed>  $raw
     * @return array<string, string>
     */
    private function stringMap(array $raw, string $key, string $path): array
    {
        $value = $raw[$key] ?? [];
        if (! is_array($value)) {
            throw InvalidManifest::badKey($path, $key, 'must be a map');
        }

        $map = [];
        foreach ($value as $mapKey => $item) {
            if (! is_string($mapKey) || ! is_string($item) || $item === '') {
                throw InvalidManifest::badKey($path, $key, 'must map names to non-empty strings');
            }
            $map[$mapKey] = $item;
        }

        return $map;
    }

    /**
     * @param  array<mixed>  $raw
     * @return array<string, list<string>>
     */
    private function listMap(array $raw, string $key, string $path): array
    {
        $value = $raw[$key] ?? [];
        if (! is_array($value)) {
            throw InvalidManifest::badKey($path, $key, 'must be a map');
        }

        $map = [];
        foreach ($value as $mapKey => $items) {
            if (! is_string($mapKey)) {
                throw InvalidManifest::badKey($path, $key, 'must map names to lists');
            }
            $map[$mapKey] = $this->asStringList($items, $key, $path);
        }

        return $map;
    }

    /**
     * @param  array<mixed>  $raw
     * @return array<string, list<class-string>>
     */
    private function events(array $raw, string $path): array
    {
        $events = [];
        foreach ($this->listMap($raw, 'events', $path) as $event => $listeners) {
            $events[$event] = [];
            foreach ($listeners as $listener) {
                if (! class_exists($listener)) {
                    throw InvalidManifest::badKey($path, 'events', "listener class [{$listener}] does not exist");
                }
                $events[$event][] = $listener;
            }
        }

        return $events;
    }

    /**
     * @param  array<mixed>  $raw
     * @return list<array{panel: string, group: string, label: string, icon: string, permission: string}>
     */
    private function nav(array $raw, string $path): array
    {
        $value = $raw['nav'] ?? [];
        if (! is_array($value) || ! array_is_list($value)) {
            throw InvalidManifest::badKey($path, 'nav', 'must be a list');
        }

        $items = [];
        foreach ($value as $item) {
            if (! is_array($item) || array_diff(array_keys($item), self::NAV_FIELDS) !== []) {
                throw InvalidManifest::badKey($path, 'nav', 'each item has only '.implode(', ', self::NAV_FIELDS));
            }
            $fields = [];
            foreach (self::NAV_FIELDS as $field) {
                $fieldValue = $item[$field] ?? null;
                if (! is_string($fieldValue) || $fieldValue === '') {
                    throw InvalidManifest::badKey($path, 'nav', "each item needs a string [{$field}]");
                }
                $fields[$field] = $fieldValue;
            }
            $items[] = [
                'panel' => $fields['panel'],
                'group' => $fields['group'],
                'label' => $fields['label'],
                'icon' => $fields['icon'],
                'permission' => $fields['permission'],
            ];
        }

        return $items;
    }

    /**
     * Each item runs a job class (`job`) or an artisan command line (`command`) on a
     * five-field `cron`, optionally in a `timezone`. A job with `queues` is dispatched
     * once to each of those queues.
     *
     * @param  array<mixed>  $raw
     * @return list<array{job: string|null, command: string|null, cron: string, timezone: string|null, queues: list<string>}>
     */
    private function schedule(array $raw, string $path): array
    {
        $value = $raw['schedule'] ?? [];
        if (! is_array($value) || ! array_is_list($value)) {
            throw InvalidManifest::badKey($path, 'schedule', 'must be a list');
        }

        $items = [];
        foreach ($value as $item) {
            if (! is_array($item) || array_diff(array_keys($item), ['job', 'command', 'cron', 'timezone', 'queues']) !== []) {
                throw InvalidManifest::badKey($path, 'schedule', 'each item needs a [job] class or a [command] and a five-field [cron]');
            }
            $job = $item['job'] ?? null;
            $command = $item['command'] ?? null;
            $cron = $item['cron'] ?? null;
            $timezone = $item['timezone'] ?? null;
            $queues = $item['queues'] ?? [];
            $runs = (is_string($job) && $job !== '') !== (is_string($command) && $command !== '');
            if (! $runs || ($job !== null && ! is_string($job)) || ($command !== null && ! is_string($command))
                || ! is_string($cron) || count(preg_split('/\s+/', trim($cron)) ?: []) !== 5) {
                throw InvalidManifest::badKey($path, 'schedule', 'each item needs a [job] class or a [command] and a five-field [cron]');
            }
            if ($timezone !== null && (! is_string($timezone) || ! in_array($timezone, timezone_identifiers_list(), true))) {
                throw InvalidManifest::badKey($path, 'schedule', '[timezone] must be a time zone name');
            }
            if (! is_array($queues) || ! array_is_list($queues) || array_filter($queues, fn (mixed $q): bool => ! is_string($q) || $q === '') !== []
                || ($queues !== [] && $job === null)) {
                throw InvalidManifest::badKey($path, 'schedule', '[queues] must be a list of queue names, for a [job]');
            }
            /** @var list<string> $queues */
            $items[] = ['job' => $job, 'command' => $command, 'cron' => $cron, 'timezone' => $timezone, 'queues' => $queues];
        }

        return $items;
    }
}
