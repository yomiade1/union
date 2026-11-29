<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources\OrganisationResource\Pages;

use App\Support\Modules\ModuleRegistry;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingScope;
use App\Support\Settings\SettingsRegistry;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use LogicException;
use Modules\Core\Panels\Admin\Pages\Concerns\EditsSettings;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Panels\Admin\Resources\OrganisationResource;

/**
 * One organisation's settings (CFG-01, CONFIGURATION.md §3): every setting whose
 * scopes allow the organisation's type, saved at the organisation. Each field
 * says where its value comes from; a lockable one can be locked for the levels
 * below; one locked above is read-only. Federations hold no settings.
 */
final class OrganisationSettings extends Page
{
    use EditsSettings {
        mount as protected mountSettings;
        content as protected settingsContent;
    }
    use InteractsWithRecord;

    /** Marks the screen for the help system (rendered by AdminPanelProvider). */
    public const string HELP_KEY = 'orgs.admin.organisation_settings';

    protected static string $resource = OrganisationResource::class;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->authorizeAccess();

        $this->mountSettings();
    }

    public function getTitle(): string
    {
        return __('orgs.settings.title', ['name' => $this->organisation()->name]);
    }

    public function content(Schema $schema): Schema
    {
        if ($this->settingDefinitions() === []) {
            return $schema->components([
                Text::make(__('orgs.settings.none', ['type' => mb_strtolower($this->organisation()->type->label())])),
            ]);
        }

        return $this->settingsContent($schema);
    }

    protected function authorizeAccess(): void
    {
        abort_unless(auth()->user()?->can('view', $this->getRecord()) === true, 403);
    }

    protected function settingScope(): SettingScope
    {
        return $this->organisation();
    }

    /**
     * @return list<SettingDefinition>
     */
    protected function settingDefinitions(): array
    {
        $registry = app(SettingsRegistry::class);
        $modules = app(ModuleRegistry::class);
        $type = $this->organisation()->settingScopeType();

        return array_values(array_filter($registry->all(), function (SettingDefinition $definition) use ($registry, $modules, $type): bool {
            $owner = $registry->owner($definition->key);

            return $definition->allowsScope($type) && (! $modules->has($owner) || $modules->isEnabled($owner));
        }));
    }

    private function organisation(): Organisation
    {
        $record = $this->getRecord();
        if (! $record instanceof Organisation) {
            throw new LogicException('Expected an organisation.');
        }

        return $record;
    }
}
