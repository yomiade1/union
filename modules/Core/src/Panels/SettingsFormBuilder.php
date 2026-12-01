<?php

declare(strict_types=1);

namespace Modules\Core\Panels;

use App\Support\Settings\LabelledScope;
use App\Support\Settings\PlatformScope;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingScope;
use App\Support\Settings\SettingsRepository;
use App\Support\Settings\SettingType;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use JsonException;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Models\User;

/**
 * Builds admin form fields from setting definitions (docs/CONFIGURATION.md §2) and
 * converts between stored values and form state. Money is kobo stored and naira
 * shown; percent is basis points stored and percent shown. Conversions use strings,
 * never floats. Selects are native and multi-selects are checkbox lists: the JavaScript
 * select cannot run under the CSP-safe Alpine build (ADR-014).
 *
 * Each field says where its value comes from at the page's scope ("Set here",
 * "Inherited from :name", "Using the default"); a field locked at a level above
 * is disabled, and a lockable setting gets a "Lock for the levels below" checkbox
 * (state `locks.<field>`).
 */
final class SettingsFormBuilder
{
    /**
     * Sections by definition group, one field per definition (and its lock checkbox).
     *
     * @param  list<SettingDefinition>  $definitions
     * @param  list<string>  $setHere  keys with a value stored at this scope
     * @param  list<string>  $secretsSet  secret keys that hold a value
     * @param  (Closure(SettingDefinition): bool)|null  $may  whether the user may change a definition (default: its permission through the gate)
     * @param  bool  $locks  whether lockable settings get the lock checkbox (false where no level is below)
     * @return list<Section>
     */
    public function sections(array $definitions, User $user, array $setHere, array $secretsSet, ?SettingScope $scope = null, ?Closure $may = null, bool $locks = true): array
    {
        $groups = [];
        foreach ($definitions as $definition) {
            $groups[$definition->group ?? 'general'][] = $definition;
        }

        $sections = [];
        foreach ($groups as $group => $items) {
            $components = [];
            foreach ($items as $definition) {
                $field = $this->field($definition, $user, in_array($definition->key, $setHere, true), in_array($definition->key, $secretsSet, true), $scope, $may);
                $components[] = $field;
                if ($locks && $definition->lockable && self::may($definition, $user, $may)
                    && app(SettingsRepository::class)->lockedAbove($definition->key, $scope ?? new PlatformScope) === null) {
                    $components[] = $this->lockField($definition);
                }
            }
            $sections[] = Section::make(self::groupLabel($group))->schema($components);
        }

        return $sections;
    }

    /**
     * @param  (Closure(SettingDefinition): bool)|null  $may
     */
    public function field(SettingDefinition $definition, User $user, bool $setHere, bool $secretSet = false, ?SettingScope $scope = null, ?Closure $may = null): Field
    {
        $name = self::fieldName($definition->key);
        $scope ??= new PlatformScope;
        $settings = app(SettingsRepository::class);
        $lockedBy = $settings->lockedAbove($definition->key, $scope);

        $field = match ($definition->type) {
            SettingType::String => TextInput::make($name),
            SettingType::Email => TextInput::make($name)->email(),
            SettingType::Url => TextInput::make($name)->url(),
            SettingType::Phone => TextInput::make($name)->tel(),
            SettingType::Text => Textarea::make($name)->rows(3),
            SettingType::RichText => RichEditor::make($name),
            SettingType::Integer, SettingType::Duration => TextInput::make($name)->integer(),
            SettingType::Money => TextInput::make($name)->numeric()->prefix('₦'),
            SettingType::Percent => TextInput::make($name)->numeric()->suffix('%'),
            SettingType::Boolean => Toggle::make($name),
            SettingType::Select => Select::make($name)->native()->options($this->options($definition)),
            SettingType::MultiSelect => CheckboxList::make($name)->options($this->options($definition))->columns(2),
            // A native colour input (no custom JavaScript, works under the strict CSP); live for the theme preview.
            SettingType::Colour => TextInput::make($name)->type('color')->live(onBlur: true),
            SettingType::Date => DatePicker::make($name)->native()->format('Y-m-d'),
            SettingType::Time => TimePicker::make($name)->native()->seconds(false)->format('H:i'),
            SettingType::Secret => TextInput::make($name)->password()->revealable(false)
                ->placeholder($secretSet ? (string) __('core.panels.settings.secret_saved') : null)
                ->helperText(__('core.panels.settings.secret_help')),
            SettingType::List => Repeater::make($name)->simple($definition->integerItems ? TextInput::make('item')->integer()->required() : TextInput::make('item')->required())->defaultItems(0),
            SettingType::KeyValue => KeyValue::make($name),
            SettingType::Json => Textarea::make($name)->rows(6)->rules(['json']),
            SettingType::Media => FileUpload::make($name)->disk('public')->directory('settings')->image(),
        };

        $disabled = ! self::may($definition, $user, $may) || $lockedBy !== null;
        $field->label(__($definition->label ?? $definition->key))
            ->hint(self::sourceLabel($settings->source($definition->key, $scope), $scope))
            ->disabled($disabled);

        if ($lockedBy !== null) {
            $field->helperText(__('core.settings.locked_by', ['name' => self::scopeLabel($lockedBy)]));
        } elseif ($definition->help !== null && trans()->has($definition->help)) {
            $field->helperText(__($definition->help));
        }

        $actions = [
            Action::make('history_'.$name)
                ->label(__('core.panels.settings.history'))
                ->link()
                ->modalHeading(__('core.panels.settings.history_heading', ['setting' => __($definition->label ?? $definition->key)]))
                ->modalContent(fn (mixed $livewire): mixed => view('core::panels.setting-history', ['revisions' => $livewire->settingHistory($definition->key)]))
                ->modalSubmitAction(false),
        ];
        if ($setHere && ! $disabled) {
            $actions[] = Action::make('reset_'.$name)
                ->label(__('core.panels.settings.reset'))
                ->link()
                ->requiresConfirmation()
                ->action(fn (mixed $livewire) => $livewire->resetSetting($definition->key));
        }

        return $field->hintActions($actions);
    }

    /**
     * Whether the user may change the definition: $may when given, else its permission through the gate.
     *
     * @param  (Closure(SettingDefinition): bool)|null  $may
     */
    public static function may(SettingDefinition $definition, User $user, ?Closure $may = null): bool
    {
        if ($definition->permission === null) {
            return false;
        }

        return $may !== null ? $may($definition) : $user->can($definition->permission);
    }

    /**
     * "Lock for the levels below": a native checkbox.
     */
    public function lockField(SettingDefinition $definition): Component
    {
        return Checkbox::make(self::lockName($definition->key))->label(__('core.settings.lock'));
    }

    /**
     * "Set here", "Inherited from :name" or "Using the default".
     */
    public static function sourceLabel(?SettingScope $source, SettingScope $scope): string
    {
        if ($source === null) {
            return (string) __('core.settings.default');
        }
        if ($source->settingScopeType() === $scope->settingScopeType() && $source->settingScopeId() === $scope->settingScopeId()) {
            return (string) __('core.panels.settings.set_here');
        }

        return (string) __('core.settings.inherited_from', ['name' => self::scopeLabel($source)]);
    }

    public static function scopeLabel(SettingScope $scope): string
    {
        return $scope instanceof LabelledScope ? $scope->settingScopeLabel() : $scope->settingScopeType();
    }

    /**
     * The form state for a stored value.
     */
    public function toState(SettingDefinition $definition, mixed $value): mixed
    {
        return match ($definition->type) {
            SettingType::Secret => null,
            SettingType::Money => is_int($value) ? self::fromMinorUnits($value) : null,
            SettingType::Percent => is_int($value) ? self::fromMinorUnits($value) : null,
            SettingType::Json => $value === null ? null : json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            SettingType::Integer, SettingType::Duration => $value,
            default => $value,
        };
    }

    /**
     * The value to save for a submitted form state. Invalid input is passed
     * through unchanged so the definition's rules report it.
     */
    public function fromState(SettingDefinition $definition, mixed $state): mixed
    {
        if ($state === '' && $definition->type->isScalar()) {
            $state = null;
        }

        return match ($definition->type) {
            SettingType::Money, SettingType::Percent => is_string($state) || is_int($state) ? self::toMinorUnits((string) $state) : $state,
            SettingType::Json => is_string($state) ? self::decodeJson($state) : $state,
            SettingType::List => is_array($state) ? array_values(array_map(
                // Whole-number lists save integers; anything else is left for the rules to refuse.
                fn (mixed $item): mixed => $definition->integerItems && is_string($item) && preg_match('/^-?\d+$/', trim($item)) === 1 ? (int) trim($item) : $item,
                array_filter(array_map(
                    fn (mixed $item): mixed => is_array($item) ? ($item['item'] ?? null) : $item,
                    $state,
                ), fn (mixed $item): bool => $item !== null && $item !== ''),
            )) : $state,
            SettingType::KeyValue, SettingType::MultiSelect => is_array($state) ? $state : [],
            // Browsers give colours in lower case.
            SettingType::Colour => is_string($state) ? strtoupper($state) : $state,
            default => $state,
        };
    }

    /**
     * A secret left empty keeps its saved value.
     */
    public function keepsOldValue(SettingDefinition $definition, mixed $state): bool
    {
        return $definition->type === SettingType::Secret && ($state === null || $state === '');
    }

    public static function fieldName(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    /** The state path of a setting's lock checkbox. */
    public static function lockName(string $key): string
    {
        return 'locks.'.self::fieldName($key);
    }

    public static function groupLabel(string $group): string
    {
        $key = 'core.panels.settings.groups.'.str_replace('.', '_', $group);

        return trans()->has($key) ? (string) __($key) : $group;
    }

    /**
     * "12.50" → 1250. Returns the input when it is not a number with at most 2 decimals.
     */
    public static function toMinorUnits(string $amount): int|string
    {
        $amount = trim(str_replace(',', '', $amount));
        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $amount, $parts) !== 1) {
            return $amount;
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '0', 2, '0');
    }

    /**
     * 1250 → "12.50".
     */
    public static function fromMinorUnits(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, string>
     */
    private function options(SettingDefinition $definition): array
    {
        $options = [];
        if ($definition->optionsTaxonomy !== null) {
            // Term names in the term order; an option without an active term falls back below.
            $options = array_intersect_key(app(Terms::class)->options($definition->optionsTaxonomy), array_flip($definition->options));
        }
        foreach (array_diff($definition->options, array_keys($options)) as $option) {
            $key = 'core.panels.settings.options.'.$option;
            $options[$option] = trans()->has($key) ? (string) __($key) : $option;
        }

        return $options;
    }

    private static function decodeJson(string $json): mixed
    {
        try {
            return json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $json;
        }
    }
}
