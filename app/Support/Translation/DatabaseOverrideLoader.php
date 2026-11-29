<?php

declare(strict_types=1);

namespace App\Support\Translation;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Translation\FileLoader;
use Throwable;

/**
 * Lang file lines with the wording saved in the admin panel on top. Overrides are
 * read once per locale and group and cached until SaveTranslation forgets them.
 */
final class DatabaseOverrideLoader extends FileLoader
{
    private const string CACHE_PREFIX = 'core:translations:';

    /**
     * @param  array<int, string>|string  $path
     */
    public function __construct(Filesystem $files, array|string $path, private readonly Container $container)
    {
        parent::__construct($files, $path);
    }

    /**
     * @param  string  $locale
     * @param  string  $group
     * @param  string|null  $namespace
     * @return array<array-key, mixed>
     */
    public function load($locale, $group, $namespace = null): array
    {
        $lines = $this->fileLines($locale, $group, $namespace);

        if ($group === '*') {
            return $lines;
        }

        foreach ($this->overrides($locale, self::prefix($group, $namespace)) as $item => $value) {
            Arr::set($lines, $item, $value);
        }

        return $lines;
    }

    /**
     * The lang file lines alone, without saved overrides.
     *
     * @return array<array-key, mixed>
     */
    public function fileLines(string $locale, string $group, ?string $namespace = null): array
    {
        return parent::load($locale, $group, $namespace);
    }

    public function forget(string $locale, string $group, ?string $namespace = null): void
    {
        $this->cache()?->forget(self::cacheKey($locale, self::prefix($group, $namespace)));
    }

    /**
     * The group part of a full key (`core` for `core.errors.not_allowed`,
     * `filament::actions` for `filament::actions.save.label`) and the item.
     *
     * @return array{0: string, 1: ?string, 2: string} group, namespace, item
     */
    public static function split(string $key): array
    {
        $namespace = null;
        if (str_contains($key, '::')) {
            [$namespace, $key] = explode('::', $key, 2);
        }
        [$group, $item] = array_pad(explode('.', $key, 2), 2, '');

        return [$group, $namespace, $item];
    }

    private static function prefix(string $group, ?string $namespace): string
    {
        return $namespace === null || $namespace === '*' ? $group : $namespace.'::'.$group;
    }

    private static function cacheKey(string $locale, string $prefix): string
    {
        return self::CACHE_PREFIX.$locale.':'.$prefix;
    }

    /**
     * @return array<string, string> item => value
     */
    private function overrides(string $locale, string $prefix): array
    {
        $read = function () use ($locale, $prefix): array {
            $start = $prefix.'.';
            $rows = $this->container->make('db')->connection()->table('translations')
                ->where('locale', $locale)
                ->where('key', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $start).'%')
                ->pluck('value', 'key');

            $items = [];
            foreach ($rows as $key => $value) {
                if (str_starts_with((string) $key, $start)) {
                    $items[substr((string) $key, strlen($start))] = (string) $value;
                }
            }

            return $items;
        };

        try {
            $cache = $this->cache();

            /** @var array<string, string> $items */
            $items = $cache === null ? $read() : $cache->rememberForever(self::cacheKey($locale, $prefix), $read);

            return $items;
        } catch (Throwable) {
            // No database or no table yet (first install, composer scripts): files only, nothing cached.
            return [];
        }
    }

    private function cache(): ?CacheRepository
    {
        return $this->container->bound('cache.store') ? $this->container->make('cache.store') : null;
    }
}
