<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use App\Support\Settings\PlatformScope;
use App\Support\Settings\SettingScope;
use App\Support\Settings\SettingsRepository;
use Illuminate\Database\ConnectionResolverInterface;
use InvalidArgumentException;
use Modules\Identity\Models\User;

/**
 * Saves an earlier revision's value again, through UpdateSetting (so it is
 * checked, versioned and audited like any other change). The lock stays as it is.
 */
final readonly class RevertSetting
{
    public function __construct(
        private UpdateSetting $update,
        private SettingsRepository $settings,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @param  SettingScope|null  $scope  the scope the revision belongs to; required below the platform
     */
    public function handle(User|string $actor, int $revisionId, ?SettingScope $scope = null): void
    {
        $connection = $this->db->connection();

        /** @var object{setting_id: int, value: string}|null $revision */
        $revision = $connection->table('setting_revisions')->where('id', $revisionId)->first(['setting_id', 'value']);
        if ($revision === null) {
            throw new InvalidArgumentException("No setting revision [{$revisionId}].");
        }

        /** @var object{key: string, scope_type: string, scope_id: int|null, locked: bool} $setting */
        $setting = $connection->table('settings')->where('id', $revision->setting_id)->sole(['key', 'scope_type', 'scope_id', 'locked']);

        $scope ??= new PlatformScope;
        if ($scope->settingScopeType() !== $setting->scope_type || $scope->settingScopeId() !== ($setting->scope_id === null ? null : (int) $setting->scope_id)) {
            throw new InvalidArgumentException("Revision [{$revisionId}] belongs to another scope.");
        }

        $value = $this->settings->decode($this->settings->definition($setting->key), $revision->value);

        $this->update->handle($actor, $setting->key, $value, $scope, (bool) $setting->locked);
    }
}
