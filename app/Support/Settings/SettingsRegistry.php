<?php

declare(strict_types=1);

namespace App\Support\Settings;

use App\Support\Modules\ModuleRegistry;
use InvalidArgumentException;

/**
 * Every setting definition from every module's Schema, enabled or not.
 */
final class SettingsRegistry
{
    /** Extra key prefixes a module may use. Core owns the brand settings. */
    private const array EXTRA_PREFIXES = ['Core' => ['brand', 'theme']];

    /** @var array<string, SettingDefinition>|null */
    private ?array $definitions = null;

    /** @var array<string, string> setting key => module name */
    private array $owners = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @return array<string, SettingDefinition>
     *
     * @throws InvalidArgumentException when a definition is invalid or two modules declare the same key
     */
    public function all(): array
    {
        return $this->definitions ??= $this->load();
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    public function get(string $key): SettingDefinition
    {
        return $this->all()[$key] ?? throw UnknownSetting::key($key);
    }

    /**
     * The name of the module that declares the setting.
     */
    public function owner(string $key): string
    {
        $this->get($key);

        return $this->owners[$key];
    }

    /**
     * @return array<string, SettingDefinition>
     */
    private function load(): array
    {
        $definitions = [];
        $owners = [];

        foreach ($this->modules->all() as $manifest) {
            $schema = $manifest->settings;
            if ($schema === null) {
                continue;
            }
            if (! is_subclass_of($schema, SettingsSchema::class)) {
                throw new InvalidArgumentException("Module [{$manifest->name}] settings class [{$schema}] must implement ".SettingsSchema::class.'.');
            }

            $prefixes = [$manifest->key(), ...(self::EXTRA_PREFIXES[$manifest->name] ?? [])];
            foreach ($schema::definitions() as $definition) {
                $definition->assertPrefix($prefixes);

                if (array_key_exists($definition->key, $definitions)) {
                    $both = [$owners[$definition->key], $manifest->name];
                    sort($both);

                    throw new InvalidArgumentException("Setting [{$definition->key}] is declared by both [{$both[0]}] and [{$both[1]}].");
                }

                $definitions[$definition->key] = $definition;
                $owners[$definition->key] = $manifest->name;
            }
        }

        ksort($definitions);
        $this->owners = $owners;

        return $definitions;
    }
}
