<?php

declare(strict_types=1);

namespace Modules\Core\Translation;

use App\Support\Modules\ModuleRegistry;
use App\Support\Translation\DatabaseOverrideLoader;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use LogicException;
use Modules\Core\Settings\Schema;

/**
 * Every lang key that exists in English, with each locale's file line, the saved
 * override and a status: `missing` (no line, or the English line copied as a stand-in),
 * `draft` or `reviewed` (an override's status; a translated file line counts as reviewed).
 */
final class Catalogue
{
    public const string SOURCE = 'en';

    public const array STATUSES = ['missing', 'draft', 'reviewed'];

    /** Group name for lang groups that no module owns (the framework's validation, auth...). */
    public const string APP = 'App';

    /** @var array<string, array<string, string>> */
    private array $files = [];

    public function __construct(
        private readonly Translator $translator,
        private readonly ModuleRegistry $modules,
        private readonly ConnectionResolverInterface $db,
    ) {}

    /**
     * @return list<string>
     */
    public static function locales(): array
    {
        return Schema::LOCALES;
    }

    /**
     * English lines by full key, from the lang files.
     *
     * @return array<string, string>
     */
    public function english(): array
    {
        return $this->fileLines(self::SOURCE);
    }

    /**
     * A locale's own file lines by full key (no fallback to English).
     *
     * @return array<string, string>
     */
    public function fileLines(string $locale): array
    {
        if (isset($this->files[$locale])) {
            return $this->files[$locale];
        }

        $loader = $this->loader();
        $lines = [];
        foreach ($this->groups() as $group) {
            $raw = $loader instanceof DatabaseOverrideLoader ? $loader->fileLines($locale, $group) : $loader->load($locale, $group);
            foreach (Arr::dot($raw) as $item => $value) {
                if (is_string($value)) {
                    $lines[$group.'.'.$item] = $value;
                }
            }
        }
        ksort($lines);

        return $this->files[$locale] = $lines;
    }

    /**
     * Saved overrides for a locale.
     *
     * @return array<string, array{id: int, value: string, status: string}>
     */
    public function overrides(string $locale): array
    {
        try {
            $found = $this->db->connection()->table('translations')->where('locale', $locale)->get(['id', 'key', 'value', 'status']);
        } catch (QueryException) {
            // Before the first migration: lang files only.
            return [];
        }

        $rows = [];
        foreach ($found as $row) {
            $rows[(string) $row->key] = ['id' => (int) $row->id, 'value' => (string) $row->value, 'status' => (string) $row->status];
        }

        return $rows;
    }

    /**
     * Lang groups with an English file, in any lang path (framework, app, modules).
     *
     * @return list<string>
     */
    public function groups(): array
    {
        $groups = [];
        foreach ($this->loader()->paths() as $path) {
            foreach (glob(rtrim($path, '/').'/'.self::SOURCE.'/*.php') ?: [] as $file) {
                $groups[] = basename($file, '.php');
            }
        }
        $groups = array_values(array_unique($groups));
        sort($groups);

        return $groups;
    }

    /**
     * The module that owns a key: the module whose key is the group, otherwise App.
     */
    public function module(string $key): string
    {
        [$group] = DatabaseOverrideLoader::split($key);
        foreach ($this->modules->all() as $manifest) {
            if ($manifest->key() === $group) {
                return $manifest->name;
            }
        }

        return self::APP;
    }

    /**
     * Rows for every English key in one locale.
     *
     * @return array<string, array{key: string, module: string, english: string, value: string, status: string, overridden: bool}>
     */
    public function rows(string $locale): array
    {
        $english = $this->english();
        $files = $this->fileLines($locale);
        $overrides = $this->overrides($locale);

        $rows = [];
        foreach ($english as $key => $source) {
            $override = $overrides[$key] ?? null;
            $file = $files[$key] ?? null;
            $rows[$key] = [
                'key' => $key,
                'module' => $this->module($key),
                'english' => $source,
                'value' => $override['value'] ?? $file ?? '',
                'status' => self::status($locale, $source, $file, $override),
                'overridden' => $override !== null,
            ];
        }

        return $rows;
    }

    /**
     * Keys missing or untranslated in a locale, by module.
     *
     * @return array<string, list<string>>
     */
    public function missing(string $locale): array
    {
        $missing = [];
        foreach ($this->rows($locale) as $key => $row) {
            if ($row['status'] === 'missing') {
                $missing[$row['module']][] = $key;
            }
        }
        ksort($missing);

        return $missing;
    }

    /**
     * @param  array{value: string, status: string}|null  $override
     */
    public static function status(string $locale, string $english, ?string $file, ?array $override): string
    {
        if ($override !== null) {
            return $locale !== self::SOURCE && $override['value'] === $english ? 'missing' : $override['status'];
        }
        if ($file === null || $file === '') {
            return 'missing';
        }

        return $locale !== self::SOURCE && $file === $english ? 'missing' : 'reviewed';
    }

    /**
     * Placeholder names in a line (`:name`), lower case, sorted, without repeats.
     *
     * @return list<string>
     */
    public static function placeholders(string $line): array
    {
        preg_match_all('/:([A-Za-z][A-Za-z0-9_]*)/', $line, $matches);
        $names = array_values(array_unique(array_map(strtolower(...), $matches[1])));
        sort($names);

        return $names;
    }

    public static function placeholdersMatch(string $english, string $value): bool
    {
        return self::placeholders($english) === self::placeholders($value);
    }

    private function loader(): FileLoader
    {
        $loader = $this->translator->getLoader();
        if (! $loader instanceof FileLoader) {
            throw new LogicException('The translation loader must read lang files.');
        }

        return $loader;
    }
}
