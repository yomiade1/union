<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Support\Facades\File;

/**
 * Finds module manifests under a base path (one folder per module, each with a
 * module.php), or reads them from the manifest cache when it exists.
 *
 * @phpstan-import-type ManifestArray from ModuleManifest
 */
final readonly class ModuleLoader
{
    public function __construct(
        private string $basePath,
        private ?string $cachePath = null,
        private ManifestValidator $validator = new ManifestValidator,
    ) {}

    public function basePath(): string
    {
        return rtrim($this->basePath, '/\\');
    }

    /**
     * Manifests by module name, from the cache when present, otherwise from disk.
     *
     * @return array<string, ModuleManifest>
     */
    public function load(): array
    {
        if ($this->cachePath !== null && is_file($this->cachePath)) {
            return $this->fromCache($this->cachePath);
        }

        return $this->discover();
    }

    /**
     * Reads and validates every module.php under the base path.
     *
     * @return array<string, ModuleManifest>
     */
    public function discover(): array
    {
        $manifests = [];
        /** @var array<string, string> $terms "taxonomy.slug" => module path that declared it */
        $terms = [];

        foreach (glob($this->basePath().'/*/module.php') ?: [] as $file) {
            $path = dirname($file);
            $raw = require $file;
            if (! is_array($raw)) {
                throw InvalidManifest::unreadable($path);
            }

            $manifest = $this->validator->validate($raw, $path);
            if (array_key_exists($manifest->name, $manifests)) {
                throw InvalidManifest::duplicate($path, $manifest->name);
            }
            $manifests[$manifest->name] = $manifest;

            foreach ($manifest->terms as $taxonomy => $items) {
                foreach ($items as $item) {
                    $id = $taxonomy.'.'.$item['slug'];
                    if (array_key_exists($id, $terms)) {
                        throw InvalidManifest::badKey($path, 'terms', "term [{$id}] is already declared in [{$terms[$id]}/module.php]");
                    }
                    $terms[$id] = $path;
                }
            }
        }

        ksort($manifests);

        return $manifests;
    }

    /**
     * Writes the discovered manifests to the cache file. Returns the number cached.
     */
    public function writeCache(): int
    {
        if ($this->cachePath === null) {
            return 0;
        }

        $manifests = $this->discover();
        $json = json_encode(
            array_values(array_map(fn (ModuleManifest $manifest): array => $manifest->toArray(), $manifests)),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );

        File::ensureDirectoryExists(dirname($this->cachePath));
        File::put(
            $this->cachePath,
            "<?php\n\ndeclare(strict_types=1);\n\n// Module manifests. Written by modules:cache, removed by modules:clear.\n\n"
            ."return json_decode('".addcslashes($json, "'\\")."', true, 512, JSON_THROW_ON_ERROR);\n",
        );

        return count($manifests);
    }

    public function clearCache(): bool
    {
        if ($this->cachePath === null || ! is_file($this->cachePath)) {
            return false;
        }

        return File::delete($this->cachePath);
    }

    /**
     * @return array<string, ModuleManifest>
     */
    private function fromCache(string $cachePath): array
    {
        $data = require $cachePath;
        if (! is_array($data)) {
            return $this->discover();
        }

        $manifests = [];
        /** @var list<ManifestArray> $data */
        foreach ($data as $item) {
            $manifest = ModuleManifest::fromArray($item);
            $manifests[$manifest->name] = $manifest;
        }

        return $manifests;
    }
}
