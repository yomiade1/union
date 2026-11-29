<?php

declare(strict_types=1);

namespace Modules\Core\Panels\Admin\Pages\Concerns;

use App\Support\Settings\PlatformScope;
use App\Support\Settings\SettingDefinition;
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
 * UpdateSetting, one call per changed key, all in one transaction.
 *
 * @property-read Schema $form
 */
trait EditsSettings
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * The definitions this page edits, at the platform scope.
     *
     * @return list<SettingDefinition>
     */
    abstract protected function settingDefinitions(): array;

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
        $state = $this->form->getState();

        $changes = [];
        $errors = [];
        foreach ($this->settingDefinitions() as $definition) {
            $field = SettingsFormBuilder::fieldName($definition->key);
            if ($definition->permission === null || ! $user->can($definition->permission) || ! array_key_exists($field, $state)) {
                continue;
            }
            if ($builder->keepsOldValue($definition, $state[$field])) {
                continue;
            }

            $value = $builder->fromState($definition, $state[$field]);
            if ($definition->type !== SettingType::Secret && $value === $settings->get($definition->key)) {
                continue;
            }

            $validator = app(ValidationFactory::class)->make(['value' => $value], $definition->validationRules());
            $validator->setAttributeNames(['value' => mb_strtolower((string) __($definition->label ?? $definition->key))]);
            if ($validator->fails()) {
                $errors['data.'.$field] = $validator->errors()->all();

                continue;
            }

            $changes[$definition->key] = $value;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($changes, $user): void {
            foreach ($changes as $key => $value) {
                app(UpdateSetting::class)->handle($user, $key, $value);
            }
        });

        $this->fillSettings();

        Notification::make()->success()->title(__('core.panels.settings.saved'))->send();
    }

    public function resetSetting(string $key): void
    {
        $definition = $this->definitionFor($key);
        app(UpdateSetting::class)->handle($this->settingsUser(), $key, $definition->default);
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

        app(RevertSetting::class)->handle($this->settingsUser(), $revisionId);
        $this->fillSettings();
        $this->unmountAction();

        Notification::make()->success()->title(__('core.panels.settings.reverted'))->send();
    }

    /**
     * The last 20 platform revisions of a setting, newest first. Values are not shown.
     *
     * @return list<array{id: int, label: string}>
     */
    public function settingHistory(string $key): array
    {
        $this->definitionFor($key);

        $rows = DB::table('setting_revisions')
            ->join('settings', 'settings.id', '=', 'setting_revisions.setting_id')
            ->leftJoin('users', 'users.id', '=', 'setting_revisions.changed_by')
            ->where('settings.key', $key)->where('settings.scope_type', 'platform')->whereNull('settings.scope_id')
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

        $state = [];
        foreach ($this->settingDefinitions() as $definition) {
            $state[SettingsFormBuilder::fieldName($definition->key)] = $builder->toState($definition, $settings->get($definition->key, new PlatformScope));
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
        $keys = DB::table('settings')->where('scope_type', 'platform')->whereNull('scope_id')
            ->whereIn('key', array_map(fn (SettingDefinition $definition): string => $definition->key, $this->settingDefinitions()))
            ->pluck('key')->all();

        return array_values(array_filter($keys, is_string(...)));
    }

    /**
     * @return list<string>
     */
    private function secretsSet(): array
    {
        $settings = app(SettingsRepository::class);
        $keys = [];
        foreach ($this->settingDefinitions() as $definition) {
            if ($definition->type === SettingType::Secret && $settings->get($definition->key) !== null) {
                $keys[] = $definition->key;
            }
        }

        return $keys;
    }
}
