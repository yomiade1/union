<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use App\Support\Permissions\PlatformPermission;
use App\Support\Settings\InvalidSettingValue;
use App\Support\Settings\PlatformScope;
use App\Support\Settings\ScopeAuthorisation;
use App\Support\Settings\SettingLocked;
use App\Support\Settings\SettingScope;
use App\Support\Settings\SettingsRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditAction;
use Modules\Core\Events\SettingChanged;
use Modules\Identity\Models\User;

/**
 * The only way a setting is written (docs/CONFIGURATION.md §2): checks who may
 * change it and where, validates, saves a revision and an audit entry in one
 * transaction, then clears the cache and fires SettingChanged after commit.
 */
final readonly class UpdateSetting
{
    /** System actors that may change any setting. Users need the definition's permission. */
    private const array SYSTEM_ACTORS = ['installer', 'system'];

    public function __construct(
        private SettingsRepository $settings,
        private Audit $audit,
        private ConnectionResolverInterface $db,
        private Dispatcher $events,
        private ValidationFactory $validation,
    ) {}

    /**
     * @throws AuthorizationException when the actor may not change the setting
     * @throws InvalidArgumentException when the setting cannot be set at this scope or cannot be locked
     * @throws SettingLocked when a level above has locked the setting
     * @throws InvalidSettingValue when the value fails validation
     */
    public function handle(User|string $actor, string $key, mixed $value, ?SettingScope $scope = null, bool $lock = false): void
    {
        $definition = $this->settings->definition($key);
        $scope ??= new PlatformScope;
        $scopeType = $scope->settingScopeType();
        $scopeId = $scope->settingScopeId();

        $this->authorise($actor, $definition->permission, $key, $scope);

        if (! $definition->allowsScope($scopeType)) {
            throw new InvalidArgumentException("The setting [{$key}] cannot be set at the [{$scopeType}] level.");
        }
        if ($lock && ! $definition->lockable) {
            throw new InvalidArgumentException("The setting [{$key}] cannot be locked.");
        }

        $locked = $this->settings->lockedAbove($key, $scope);
        if ($locked !== null) {
            throw SettingLocked::byAncestor($key, $locked->settingScopeType());
        }

        $validator = $this->validation->make(['value' => $value], $definition->validationRules());
        if ($validator->fails()) {
            throw new InvalidSettingValue($key, array_values(array_map(strval(...), $validator->errors()->all())));
        }

        $value = $definition->type->cast($value);
        $stored = $this->settings->encode($definition, $value);
        $userId = $actor instanceof User ? $actor->id : null;
        $connection = $this->connection();

        $connection->transaction(function () use ($connection, $definition, $key, $value, $stored, $scopeType, $scopeId, $lock, $userId, $actor): void {
            $now = Carbon::now();
            $query = fn () => $connection->table('settings')
                ->where('key', $key)
                ->where('scope_type', $scopeType)
                ->when($scopeId === null, fn ($q) => $q->whereNull('scope_id'), fn ($q) => $q->where('scope_id', $scopeId));

            /** @var object{id: int, value: string, locked: bool, version: int}|null $row */
            $row = $query()->lockForUpdate()->first(['id', 'value', 'locked', 'version']);

            if ($row === null) {
                $version = 1;
                $before = ['value' => null, 'locked' => false];
                $id = (int) $connection->table('settings')->insertGetId([
                    'key' => $key,
                    'scope_type' => $scopeType,
                    'scope_id' => $scopeId,
                    'value' => $stored,
                    'locked' => $lock,
                    'version' => $version,
                    'updated_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $id = (int) $row->id;
                $version = (int) $row->version + 1;
                $before = ['value' => $this->settings->decode($definition, $row->value), 'locked' => (bool) $row->locked];
                $query()->update([
                    'value' => $stored,
                    'locked' => $lock,
                    'version' => $version,
                    'updated_by' => $userId,
                    'orphaned_at' => null,
                    'updated_at' => $now,
                ]);
            }

            $connection->table('setting_revisions')->insert([
                'setting_id' => $id,
                'value' => $stored,
                'version' => $version,
                'changed_by' => $userId,
                'created_at' => $now,
            ]);

            // Values are keyed `value`: the audit mask matches key substrings, and setting keys such as brand.code would be masked.
            $this->audit->by($actor)->recordFor(
                AuditAction::SETTING_UPDATED,
                'setting',
                (string) $id,
                $before,
                ['value' => $value, 'locked' => $lock],
                [
                    'key' => $key,
                    'scope_type' => $scopeType,
                    'scope_id' => $scopeId,
                    'version' => $version,
                    'sensitive' => $definition->sensitive ? ['value'] : [],
                ],
            );

            $connection->afterCommit(function () use ($key, $scopeType, $scopeId): void {
                $this->settings->forget($key);
                $this->events->dispatch(new SettingChanged($key, $scopeType, $scopeId));
            });
        });
    }

    /**
     * A user needs the definition's permission: at the level when it decides that
     * itself (an organisation), else as a platform permission (no organisation
     * team, so a role held in an organisation never counts here).
     */
    private function authorise(User|string $actor, ?string $permission, string $key, SettingScope $scope): void
    {
        $allowed = match (true) {
            ! $actor instanceof User => in_array($actor, self::SYSTEM_ACTORS, true),
            $permission === null => false,
            $scope instanceof ScopeAuthorisation => $scope->userMay($actor, $permission),
            default => PlatformPermission::check($actor, $permission),
        };

        if (! $allowed) {
            throw new AuthorizationException("This actor may not change the setting [{$key}].");
        }
    }

    private function connection(): Connection
    {
        $connection = $this->db->connection();
        if (! $connection instanceof Connection) {
            throw new LogicException('Settings need a database connection.');
        }

        return $connection;
    }
}
