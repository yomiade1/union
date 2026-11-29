<?php

declare(strict_types=1);

namespace Modules\Core\Flags;

use Illuminate\Database\ConnectionResolverInterface;
use InvalidArgumentException;
use Laravel\Pennant\FeatureManager;
use Modules\Identity\Models\User;

/**
 * Feature flags defined by modules (in their service providers) on top of Pennant.
 * Owners choose a rule per flag: the module's default, on, off, or on for chosen
 * users. The rule is kept in Pennant's table under a reserved scope; resolved
 * values Pennant stores are cleared whenever the rule changes.
 *
 * @phpstan-type Rule array{mode: string, users: list<int>}
 */
final class FeatureFlags
{
    public const string RULE_SCOPE = '__rule';

    public const array MODES = ['default', 'on', 'off', 'users'];

    /** @var array<string, array{label: string, default: bool}> */
    private array $flags = [];

    /** @var array<string, Rule> */
    private array $rules = [];

    public function __construct(
        private readonly FeatureManager $features,
        private readonly ConnectionResolverInterface $db,
    ) {}

    /**
     * @param  string  $label  lang key shown in the admin panel
     */
    public function define(string $name, string $label, bool $default = false): void
    {
        $this->flags[$name] = ['label' => $label, 'default' => $default];
        $this->features->define($name, fn (mixed $scope): bool => $this->resolve($name, $scope));
    }

    /**
     * @return array<string, array{label: string, default: bool}>
     */
    public function all(): array
    {
        ksort($this->flags);

        return $this->flags;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->flags);
    }

    /**
     * @return Rule
     */
    public function rule(string $name): array
    {
        if (array_key_exists($name, $this->rules)) {
            return $this->rules[$name];
        }

        $raw = $this->db->connection()->table('features')
            ->where('name', $name)->where('scope', self::RULE_SCOPE)->value('value');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        $mode = is_array($decoded) && is_string($decoded['mode'] ?? null) && in_array($decoded['mode'], self::MODES, true) ? $decoded['mode'] : 'default';
        $users = is_array($decoded) && is_array($decoded['users'] ?? null)
            ? array_values(array_map(intval(...), array_filter($decoded['users'], is_numeric(...))))
            : [];

        return $this->rules[$name] = ['mode' => $mode, 'users' => $users];
    }

    /**
     * Saves the rule and clears every stored value of the flag. Use SetFeatureFlag,
     * which checks permission and audits.
     *
     * @param  Rule  $rule
     */
    public function store(string $name, array $rule): void
    {
        if (! $this->has($name)) {
            throw new InvalidArgumentException("Unknown feature flag [{$name}].");
        }

        $connection = $this->db->connection();
        $connection->table('features')->where('name', $name)->delete();
        $connection->table('features')->insert([
            'name' => $name,
            'scope' => self::RULE_SCOPE,
            'value' => json_encode($rule, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        unset($this->rules[$name]);
        $this->features->flushCache();
    }

    public function resolve(string $name, mixed $scope): bool
    {
        $rule = $this->rule($name);

        return match ($rule['mode']) {
            'on' => true,
            'off' => false,
            'users' => $scope instanceof User && in_array($scope->id, $rule['users'], true),
            default => $this->flags[$name]['default'] ?? false,
        };
    }
}
