<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use JsonException;
use stdClass;

/**
 * Scaffolds a module with the folder layout in AGENTS.md §6, from stubs/module.
 */
final class ModuleMakeCommand extends Command
{
    protected $signature = 'module:make
        {name : StudlyCase module name, for example GroupBuys}
        {--path= : Folder that holds the modules (default: modules/)}
        {--composer= : composer.json to add the PSR-4 entry to (default: the project one)}
        {--no-dump : Do not run composer dump-autoload}';

    protected $description = 'Create a new module';

    private const array LOCALES = ['en', 'pcm', 'ha', 'yo', 'ig'];

    private const array EMPTY_FOLDERS = [
        'database/migrations',
        'database/factories',
        'resources/views',
        'routes',
        'tests/Unit',
    ];

    public function handle(): int
    {
        $name = (string) $this->argument('name');
        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $name) !== 1) {
            $this->components->error("Module names are StudlyCase, for example GroupBuys. [{$name}] is not.");

            return self::FAILURE;
        }

        $base = rtrim((string) ($this->option('path') ?: base_path('modules')), '/\\');
        $composer = (string) ($this->option('composer') ?: base_path('composer.json'));
        $module = "{$base}/{$name}";

        if (file_exists($module)) {
            $this->components->error("Module [{$name}] already exists at [{$module}].");

            return self::FAILURE;
        }

        $key = strtolower($name);
        $replace = [
            '{{ name }}' => $name,
            '{{ key }}' => $key,
            '{{ label }}' => Str::headline($name),
        ];

        $this->fromStub('module.php.stub', "{$module}/module.php", $replace);
        $this->fromStub('src/ServiceProvider.php.stub', "{$module}/src/{$name}ServiceProvider.php", $replace);
        $this->fromStub('tests/Feature/ModuleTest.php.stub', "{$module}/tests/Feature/{$name}ModuleTest.php", $replace);
        foreach (self::LOCALES as $locale) {
            $stub = $locale === 'en' ? 'lang/en.php.stub' : 'lang/locale.php.stub';
            $this->fromStub($stub, "{$module}/lang/{$locale}/{$key}.php", $replace);
        }
        foreach (self::EMPTY_FOLDERS as $folder) {
            File::ensureDirectoryExists("{$module}/{$folder}");
            File::put("{$module}/{$folder}/.gitkeep", '');
        }

        if (! $this->addAutoloadEntry($composer, $name, "{$module}/src/")) {
            return self::FAILURE;
        }

        if (! $this->option('no-dump')) {
            $result = Process::path(dirname($composer))->run(['composer', 'dump-autoload']);
            if ($result->failed()) {
                $this->components->error('composer dump-autoload failed: '.trim($result->errorOutput()));

                return self::FAILURE;
            }
        }

        $this->components->info("Module [{$name}] created at [{$module}]. Run platform:sync to register it.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function fromStub(string $stub, string $target, array $replace): void
    {
        $contents = File::get(base_path("stubs/module/{$stub}"));
        File::ensureDirectoryExists(dirname($target));
        File::put($target, strtr($contents, $replace));
    }

    private function addAutoloadEntry(string $composer, string $name, string $source): bool
    {
        try {
            $json = json_decode(File::get($composer), false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->components->error("Could not read [{$composer}]: {$exception->getMessage()}");

            return false;
        }
        if (! $json instanceof stdClass) {
            $this->components->error("[{$composer}] is not a JSON object.");

            return false;
        }

        $root = rtrim(str_replace('\\', '/', dirname($composer)), '/').'/';
        $source = str_replace('\\', '/', $source);
        $relative = str_starts_with($source, $root) ? substr($source, strlen($root)) : $source;

        $json->autoload ??= new stdClass;
        $json->autoload->{'psr-4'} ??= new stdClass;
        $json->autoload->{'psr-4'}->{"Modules\\{$name}\\"} = $relative;

        File::put($composer, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");

        return true;
    }
}
