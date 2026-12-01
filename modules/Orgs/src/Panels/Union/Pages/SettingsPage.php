<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Union\Pages;

use App\Support\Modules\ModuleRegistry;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingScope;
use App\Support\Settings\SettingsRegistry;
use App\Support\Settings\SettingType;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Panels\Admin\Pages\Concerns\EditsSettings;
use Modules\Identity\Models\User;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;

/**
 * Settings for the current organisation in the union portal (CFG-01,
 * CONFIGURATION §3): every setting whose scopes allow the organisation's type,
 * whose module is on, and whose permission the person holds there (OrgAccess,
 * so a role at a level above counts). Saved at the organisation through
 * UpdateSetting. A value locked above is read-only and says by whom; the lock
 * checkbox is offered only at a union or council (a branch has no level below).
 */
final class SettingsPage extends Page
{
    use EditsSettings;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'orgs.union.settings';

    protected static ?string $slug = 'settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    /** Last in the nav. */
    protected static ?int $navigationSort = 1000;

    public static function canAccess(): bool
    {
        return self::definitionsFor(self::currentUser(), self::tenant()) !== [];
    }

    public static function getNavigationLabel(): string
    {
        return __('orgs.union.settings.nav');
    }

    public function getTitle(): string
    {
        return __('orgs.union.settings.title');
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);

        $this->fillSettings();
    }

    protected function settingScope(): SettingScope
    {
        $tenant = self::tenant();
        abort_unless($tenant instanceof Organisation, 404);

        return $tenant;
    }

    /**
     * @return list<SettingDefinition>
     */
    protected function settingDefinitions(): array
    {
        return self::definitionsFor(self::currentUser(), self::tenant());
    }

    protected function maySetting(SettingDefinition $definition): bool
    {
        $user = self::currentUser();
        $tenant = self::tenant();

        return $definition->permission !== null && $user !== null && $tenant instanceof Organisation
            && OrgAccess::allows($user, $definition->permission, $tenant);
    }

    protected function offersLocks(): bool
    {
        return in_array(self::tenant()?->type, [OrganisationType::Union, OrganisationType::Council], true);
    }

    /**
     * @return list<SettingDefinition>
     */
    private static function definitionsFor(?User $user, ?Organisation $tenant): array
    {
        if ($user === null || $tenant === null) {
            return [];
        }

        $registry = app(SettingsRegistry::class);
        $modules = app(ModuleRegistry::class);
        $type = $tenant->settingScopeType();
        $allowed = [];

        return array_values(array_filter($registry->all(), function (SettingDefinition $definition) use ($registry, $modules, $type, $user, $tenant, &$allowed): bool {
            $owner = $registry->owner($definition->key);
            $permission = $definition->permission;
            if ($permission === null || $definition->type === SettingType::Secret || ! $definition->allowsScope($type)
                || ($modules->has($owner) && ! $modules->isEnabled($owner))) {
                return false;
            }

            // One check per permission, not per definition.
            return $allowed[$permission] ??= OrgAccess::allows($user, $permission, $tenant);
        }));
    }

    private static function currentUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    private static function tenant(): ?Organisation
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Organisation ? $tenant : null;
    }
}
