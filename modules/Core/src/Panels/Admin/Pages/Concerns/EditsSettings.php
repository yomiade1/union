<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages\Concerns;

use App\Support\Settings\PlatformScope;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingScope;
use App\Support\Settings\SettingsRepository;
use App\Support\Settings\SettingType;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Actions\RevertSetting;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Panels\SettingsFormBuilder;
use Modules\Identity\Models\User;

/**
 * A page whose form is generated from setting definitions and saved through
 * UpdateSetting, one call per changed key, all in one transaction, at the
 * page's scope (the platform unless settingScope() says otherwise). Lockable
 * settings save their "Lock for the levels below" checkbox too; a setting
 * locked at a level above is not saved.
 *
 * @property-read Schema $form
 */
trait EditsSettings
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * The definitions this page edits.
     *
     * @return list<SettingDefinition>
     */
    abstract protected function settingDefinitions(): array;

    /**
     * The level this page reads and writes.
     */
    protected function settingScope(): SettingScope
    {
        return new PlatformScope;
    }

    /**
     * Whether the signed-in user may change the definition here (default: its permission through the gate).
     */
    protected function maySetting(SettingDefinition $definition): bool
    {
        return SettingsFormBuilder::may($definition, $this->settingsUser());
    }

    /**
     * Whether this page offers "Lock for the levels below" (false at a level with nothing below it).
     */
    protected function offersLocks(): bool
    {
        return true;
    }

    public function mount(): void
    {
        $this->fillSettings();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components(app(SettingsFormBuilder::class)->sections(
                $this->settingDefinitions(),
                $this->settingsUser(),
                $this->keysSetHere(),
                $this->secretsSet(),
                $this->settingScope(),
                $this->maySetting(...),
                $this->offersLocks(),
            ))
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('core.panels.settings.save'))->submit('save')->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $builder = app(SettingsFormBuilder::class);
        $settings = app(SettingsRepository::class);
        $user = $this->settingsUser();
        $scope = $this->settingScope();
        $state = $this->form->getState();
        $locksState = is_array($state['locks'] ?? null) ? $state['locks'] : [];
        $lockedHere = $this->locksHere();

        $changes = [];
        $errors = [];
        foreach ($this->settingDefinitions() as $definition) {
            $field = SettingsFormBuilder::fieldName($definition->key);
            if (! $this->maySetting($definition) || ! array_key_exists($field, $state)) {
                continue;
            }
            if ($settings->lockedAbove($definition->key, $scope) !== null) {
                continue;
            }
            if ($builder->keepsOldValue($definition, $state[$field])) {
                continue;
            }

            $lock = $this->offersLocks()
                ? $definition->lockable && ($locksState[$field] ?? false) === true
                : $lockedHere[$definition->key] ?? false;
            $value = $builder->fromState($definition, $state[$field]);
            $lockChanged = $lock !== ($lockedHere[$definition->key] ?? false);
            if ($definition->type !== SettingType::Secret && ! $lockChanged && $value === $settings->get($definition->key, $scope)) {
                continue;
            }

            $validator = app(ValidationFactory::class)->make(['value' => $value], $definition->validationRules());
            $validator->setAttributeNames(['value' => mb_strtolower((string) __($definition->label ?? $definition->key))]);
            if ($validator->fails()) {
                $errors['data.'.$field] = $validator->errors()->all();

                continue;
            }

            $changes[$definition->key] = [$value, $lock];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($changes, $user, $scope): void {
            foreach ($changes as $key => [$value, $lock]) {
                app(UpdateSetting::class)->handle($user, $key, $value, $scope, $lock);
            }
        });

        $this->fillSettings();

        Notification::make()->success()->title(__('core.panels.settings.saved'))->send();
    }

    public function resetSetting(string $key): void
    {
        $definition = $this->definitionFor($key);
        app(UpdateSetting::class)->handle($this->settingsUser(), $key, $definition->default, $this->settingScope(), $this->locksHere()[$key] ?? false);
        $this->fillSettings();

        Notification::make()->success()->title(__('core.panels.settings.reset_done'))->send();
    }

    public function revertSetting(int $revisionId): void
    {
        /** @var string|null $key */
        $key = DB::table('setting_revisions')->join('settings', 'settings.id', '=', 'setting_revisions.setting_id')
            ->where('setting_revisions.id', $revisionId)->value('settings.key');
        if ($key === null) {
            return;
        }
        $this->definitionFor($key);

        app(RevertSetting::class)->handle($this->settingsUser(), $revisionId, $this->settingScope());
        $this->fillSettings();
        $this->unmountAction();

        Notification::make()->success()->title(__('core.panels.settings.reverted'))->send();
    }

    /**
     * The last 20 revisions of a setting at this page's scope, newest first. Values are not shown.
     *
     * @return list<array{id: int, label: string}>
     */
    public function settingHistory(string $key): array
    {
        $this->definitionFor($key);
        $scope = $this->settingScope();

        $rows = DB::table('setting_revisions')
            ->join('settings', 'settings.id', '=', 'setting_revisions.setting_id')
            ->leftJoin('users', 'users.id', '=', 'setting_revisions.changed_by')
            ->where('settings.key', $key)->where('settings.scope_type', $scope->settingScopeType())
            ->when($scope->settingScopeId() === null, fn ($q) => $q->whereNull('settings.scope_id'), fn ($q) => $q->where('settings.scope_id', $scope->settingScopeId()))
            ->orderByDesc('setting_revisions.version')->limit(20)
            ->get(['setting_revisions.id', 'setting_revisions.version', 'setting_revisions.created_at', 'users.name']);

        $history = [];
        foreach ($rows as $row) {
            /** @var object{id: int, version: int, created_at: string, name: string|null} $row */
            $history[] = [
                'id' => (int) $row->id,
                'label' => (string) __('core.panels.settings.history_row', [
                    'version' => $row->version,
                    'when' => Carbon::parse($row->created_at)->diffForHumans(),
                    'who' => $row->name ?? __('core.panels.settings.history_system'),
                ]),
            ];
        }

        return $history;
    }

    protected function fillSettings(): void
    {
        $builder = app(SettingsFormBuilder::class);
        $settings = app(SettingsRepository::class);
        $scope = $this->settingScope();
        $lockedHere = $this->locksHere();

        $state = ['locks' => []];
        foreach ($this->settingDefinitions() as $definition) {
            $field = SettingsFormBuilder::fieldName($definition->key);
            $state[$field] = $builder->toState($definition, $settings->get($definition->key, $scope));
            if ($definition->lockable) {
                $state['locks'][$field] = $lockedHere[$definition->key] ?? false;
            }
        }

        $this->form->fill($state);
    }

    protected function settingsUser(): User
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            throw new LogicException('Settings pages need a signed-in user.');
        }

        return $user;
    }

    private function definitionFor(string $key): SettingDefinition
    {
        foreach ($this->settingDefinitions() as $definition) {
            if ($definition->key === $key) {
                return $definition;
            }
        }

        abort(404);
    }

    /**
     * @return list<string>
     */
    private function keysSetHere(): array
    {
        return array_keys($this->locksHere());
    }

    /**
     * Keys of this page's definitions stored at its scope, with their lock flag.
     *
     * @return array<string, bool>
     */
    private function locksHere(): array
    {
        $scope = $this->settingScope();
        $rows = DB::table('settings')->where('scope_type', $scope->settingScopeType())
            ->when($scope->settingScopeId() === null, fn ($q) => $q->whereNull('scope_id'), fn ($q) => $q->where('scope_id', $scope->settingScopeId()))
            ->whereIn('key', array_map(fn (SettingDefinition $definition): string => $definition->key, $this->settingDefinitions()))
            ->get(['key', 'locked']);

        $locks = [];
        foreach ($rows as $row) {
            /** @var object{key: string, locked: bool} $row */
            $locks[(string) $row->key] = (bool) $row->locked;
        }

        return $locks;
    }

    /**
     * @return list<string>
     */
    private function secretsSet(): array
    {
        $settings = app(SettingsRepository::class);
        $scope = $this->settingScope();
        $keys = [];
        foreach ($this->settingDefinitions() as $definition) {
            if ($definition->type === SettingType::Secret && $settings->get($definition->key, $scope) !== null) {
                $keys[] = $definition->key;
            }
        }

        return $keys;
    }
}
