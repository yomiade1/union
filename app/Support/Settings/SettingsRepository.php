<?php

declare(strict_types=1);

namespace App\Support\Settings;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;

/**
 * Reads settings through the scope cascade (docs/CONFIGURATION.md §3) and caches
 * each resolved value. Writes go through Modules\Core\Actions\UpdateSetting only.
 */
final readonly class SettingsRepository
{
    private const string PREFIX = 'settings:v1:';

    public function __construct(
        private SettingsRegistry $registry,
        private ConnectionResolverInterface $db,
        private Cache $cache,
        private Encrypter $encrypter,
    ) {}

    public function definition(string $key): SettingDefinition
    {
        return $this->registry->get($key);
    }

    /**
     * The resolved value: a locked ancestor's value, else the nearest stored value
     * at an allowed level, else the definition's default.
     *
     * @throws UnknownSetting
     */
    public function get(string $key, ?SettingScope $scope = null): mixed
    {
        $definition = $this->registry->get($key);
        $scope ??= new PlatformScope;
        $cacheKey = self::PREFIX.$key.':'.$scope->settingScopeType().':'.($scope->settingScopeId() ?? 'null');

        $entry = $this->cache->get($cacheKey);
        if (! is_array($entry) || ! array_key_exists('found', $entry)) {
            $entry = $this->resolve($definition, $scope);
            if ($entry === null) {
                // No settings table yet (before the first migration): defaults, not cached.
                return $definition->default;
            }

            $this->cache->forever($cacheKey, $entry);
            $this->index($key, $cacheKey);
        }

        // Sensitive values stay encrypted in the cache and are decrypted here.
        return $entry['found'] === true ? $this->decode($definition, $entry['raw']) : $definition->default;
    }

    /**
     * Values of every public setting, safe to send to the browser.
     *
     * @return array<string, mixed>
     */
    public function publicValues(?SettingScope $scope = null): array
    {
        $values = [];
        foreach ($this->registry->all() as $key => $definition) {
            if ($definition->public) {
                $values[$key] = $this->get($key, $scope);
            }
        }

        return $values;
    }

    /**
     * Clears the cached value of the key at every scope.
     */
    public function forget(string $key): void
    {
        $indexKey = self::PREFIX.'index:'.$key;
        $index = $this->cache->get($indexKey, []);

        foreach (is_array($index) ? $index : [] as $cacheKey) {
            if (is_string($cacheKey)) {
                $this->cache->forget($cacheKey);
            }
        }
        $this->cache->forget($indexKey);
    }

    /**
     * The scope and each level above it, nearest first, ending at the platform.
     *
     * @return list<SettingScope>
     */
    public static function chain(SettingScope $scope): array
    {
        $chain = [];
        for ($level = $scope; $level !== null; $level = $level->settingParent()) {
            $chain[] = $level;
        }

        if ($chain[count($chain) - 1]->settingScopeType() !== SettingScope::PLATFORM) {
            $chain[] = new PlatformScope;
        }

        return $chain;
    }

    /**
     * The nearest level above the scope where the key is stored and locked, if any.
     */
    public function lockedAbove(string $key, SettingScope $scope): ?SettingScope
    {
        $ancestors = array_slice(self::chain($scope), 1);
        if ($ancestors === []) {
            return null;
        }

        $rows = $this->rows($key, $ancestors);
        foreach ($ancestors as $level) {
            $row = $rows[self::scopeId($level)] ?? null;
            if ($row !== null && $row['locked']) {
                return $level;
            }
        }

        return null;
    }

    /**
     * JSON for the value column. Sensitive values are stored as {"enc": "..."}.
     */
    public function encode(SettingDefinition $definition, mixed $value): string
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($definition->sensitive) {
            return json_encode(['enc' => $this->encrypter->encryptString($json)], JSON_THROW_ON_ERROR);
        }

        return $json;
    }

    /**
     * The PHP value of a stored value column (JSON text or already decoded).
     */
    public function decode(SettingDefinition $definition, mixed $raw): mixed
    {
        $value = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : $raw;

        if ($definition->sensitive && is_array($value) && is_string($value['enc'] ?? null)) {
            $value = json_decode($this->encrypter->decryptString($value['enc']), true, 512, JSON_THROW_ON_ERROR);
        }

        return $definition->type->cast($value);
    }

    /**
     * The level whose stored value wins at the scope (a locked ancestor first, then
     * the nearest stored value at an allowed level), or null when the default applies.
     * Not cached: for the admin panel.
     *
     * @throws UnknownSetting
     */
    public function source(string $key, SettingScope $scope): ?SettingScope
    {
        $definition = $this->registry->get($key);
        $chain = $this->allowedChain($definition, $scope);

        return $this->winner($chain, $this->rows($key, $chain))[0];
    }

    /**
     * @return array{found: bool, raw: string|null}|null null when the settings table does not exist yet
     */
    private function resolve(SettingDefinition $definition, SettingScope $scope): ?array
    {
        $chain = $this->allowedChain($definition, $scope);

        try {
            $rows = $this->rows($definition->key, $chain);
        } catch (QueryException $e) {
            // 42P01: undefined table.
            if ($e->getCode() === '42P01') {
                return null;
            }

            throw $e;
        }

        $raw = $this->winner($chain, $rows)[1];

        return $raw === null ? ['found' => false, 'raw' => null] : ['found' => true, 'raw' => $raw];
    }

    /**
     * The scope's chain without the levels the definition does not allow.
     *
     * @return list<SettingScope>
     */
    private function allowedChain(SettingDefinition $definition, SettingScope $scope): array
    {
        return array_values(array_filter(
            self::chain($scope),
            fn (SettingScope $level): bool => $definition->allowsScope($level->settingScopeType()),
        ));
    }

    /**
     * The winning level and its stored value: the highest locked level, else the nearest stored one.
     *
     * @param  list<SettingScope>  $chain
     * @param  array<string, array{value: string, locked: bool}>  $rows
     * @return array{0: SettingScope|null, 1: string|null}
     */
    private function winner(array $chain, array $rows): array
    {
        foreach (array_reverse($chain) as $level) {
            $row = $rows[self::scopeId($level)] ?? null;
            if ($row !== null && $row['locked']) {
                return [$level, $row['value']];
            }
        }

        foreach ($chain as $level) {
            $row = $rows[self::scopeId($level)] ?? null;
            if ($row !== null) {
                return [$level, $row['value']];
            }
        }

        return [null, null];
    }

    /**
     * Stored rows for the key at the given levels, in one query.
     *
     * @param  list<SettingScope>  $levels
     * @return array<string, array{value: string, locked: bool}>
     */
    private function rows(string $key, array $levels): array
    {
        if ($levels === []) {
            return [];
        }

        $rows = $this->db->connection()->table('settings')
            ->where('key', $key)
            ->where(function (Builder $query) use ($levels): void {
                foreach ($levels as $level) {
                    $query->orWhere(function (Builder $query) use ($level): void {
                        $query->where('scope_type', $level->settingScopeType());
                        $id = $level->settingScopeId();
                        $id === null ? $query->whereNull('scope_id') : $query->where('scope_id', $id);
                    });
                }
            })
            ->get(['scope_type', 'scope_id', 'value', 'locked']);

        $byScope = [];
        foreach ($rows as $row) {
            /** @var object{scope_type: string, scope_id: int|null, value: string, locked: bool} $row */
            $byScope[$row->scope_type.':'.($row->scope_id ?? 'null')] = ['value' => (string) $row->value, 'locked' => (bool) $row->locked];
        }

        return $byScope;
    }

    private static function scopeId(SettingScope $scope): string
    {
        return $scope->settingScopeType().':'.($scope->settingScopeId() ?? 'null');
    }

    private function index(string $key, string $cacheKey): void
    {
        $indexKey = self::PREFIX.'index:'.$key;
        $index = $this->cache->get($indexKey, []);
        $index = is_array($index) ? $index : [];

        if (! in_array($cacheKey, $index, true)) {
            $index[] = $cacheKey;
            $this->cache->forever($indexKey, $index);
        }
    }
}
