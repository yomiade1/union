<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\RequirementSetResource\RelationManagers;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Core\Translation\Catalogue;
use Modules\Partners\Actions\RetireRequirement;
use Modules\Partners\Actions\SaveRequirement;
use Modules\Partners\Data\RequirementData;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource;
use Modules\Partners\Requirements\RequirementRules;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * The requirements of a set, on its edit page (S4.09): add, change and retire,
 * through SaveRequirement and RetireRequirement. Key and type are fixed once
 * saved. The rules fields follow the chosen type. Order is the `sort` number
 * (no drag: ADR-023). Retired requirements stay in the list with a badge.
 */
final class RequirementsRelationManager extends RelationManager
{
    protected static string $relationship = 'requirements';

    /** The form field that shows a rules error, per type. */
    private const array RULES_FIELD = [
        'field' => 'rule_fields',
        'question' => 'rule_kind',
        'training' => 'rule_url',
        'document' => 'rule_formats',
        'check' => 'rule_check',
        'bank_account' => 'type',
        'brand' => 'rule_needs_logo',
        'locations' => 'rule_min',
        'agreement' => 'type',
        'team' => 'type',
        'offer' => 'rule_min',
    ];

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('partners.admin.requirements.requirements');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return RequirementSetResource::canEdit($ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        $is = fn (RequirementType ...$types): Closure => fn (Get $get): bool => in_array(self::typeOf($get('type')), $types, true);

        return $schema->columns(2)->components([
            TextInput::make('key')->label(__('partners.admin.requirements.key'))
                ->helperText(__('partners.admin.requirements.key_hint'))
                ->required()->maxLength(Requirement::KEY_MAX)->regex(Requirement::KEY_PATTERN)
                ->live(onBlur: true)
                ->disabledOn('edit'),
            Select::make('type')->label(__('partners.admin.requirements.type'))->native()
                ->options(self::typeOptions())
                ->required()->live()
                ->disabledOn('edit'),
            Select::make('group')->label(__('partners.admin.requirements.group'))->native()
                ->options(self::groupOptions())->required()->default(RequirementGroup::Business->value),
            TextInput::make('minutes')->label(__('partners.admin.requirements.minutes'))
                ->integer()->minValue(1)->maxValue(SaveRequirement::MINUTES_MAX)->required()->default(2),
            TextInput::make('sort')->label(__('partners.admin.requirements.sort'))
                ->helperText(__('partners.admin.requirements.sort_hint'))
                ->integer()->minValue(0)->maxValue(10000)->required()->default(0),
            TextInput::make('help_key')->label(__('partners.admin.requirements.help_key'))
                ->maxLength(120)->regex('/^[a-z0-9_.]+$/'),
            Toggle::make('blocking')->label(__('partners.admin.requirements.blocking'))
                ->helperText(__('partners.admin.requirements.blocking_hint'))->default(true),
            Toggle::make('waivable')->label(__('partners.admin.requirements.waivable'))
                ->helperText(__('partners.admin.requirements.waivable_hint'))->default(false),
            Toggle::make('auto_pass')->label(__('partners.admin.requirements.auto_pass'))
                ->helperText(__('partners.admin.requirements.auto_pass_hint'))->default(false)
                ->visible($is(RequirementType::Check)),
            Toggle::make('expires')->label(__('partners.admin.requirements.expires'))
                ->helperText(__('partners.admin.requirements.expires_hint'))->default(false)
                ->visible($is(RequirementType::Document)),

            Section::make(__('partners.admin.requirements.rules'))
                ->description(__('partners.admin.requirements.rules_hint'))
                ->columnSpanFull()->columns(2)
                ->visible(fn (Get $get): bool => ! in_array(self::typeOf($get('type')), [null, RequirementType::BankAccount, RequirementType::Agreement], true))
                ->schema([
                    CheckboxList::make('rule_fields')->label(__('partners.admin.requirements.rule_fields'))
                        ->options(self::fieldOptions())->required()->maxItems(6)->live()
                        ->visible($is(RequirementType::Field)),
                    CheckboxList::make('rule_required')->label(__('partners.admin.requirements.rule_required'))
                        ->helperText(__('partners.admin.requirements.rule_required_hint'))
                        ->options(self::fieldOptions())
                        ->visible($is(RequirementType::Field)),
                    Select::make('rule_kind')->label(__('partners.admin.requirements.rule_kind'))->native()
                        ->options(self::kindOptions())->required()->live()->default('text')
                        ->visible($is(RequirementType::Question)),
                    TextInput::make('rule_max')->label(__('partners.admin.requirements.rule_max'))
                        ->integer()->minValue(1)->maxValue(1000)
                        ->visible(fn (Get $get): bool => self::typeOf($get('type')) === RequirementType::Question
                            && ! in_array($get('rule_kind'), ['select', 'yes_no'], true)),
                    Textarea::make('rule_options')->label(__('partners.admin.requirements.rule_options'))
                        ->helperText(__('partners.admin.requirements.rule_options_hint'))->rows(4)->required()
                        ->visible(fn (Get $get): bool => self::typeOf($get('type')) === RequirementType::Question && $get('rule_kind') === 'select'),
                    TextInput::make('rule_url')->label(__('partners.admin.requirements.rule_url'))
                        ->helperText(__('partners.admin.requirements.rule_url_hint'))
                        ->url()->startsWith(['https://'])->maxLength(500)->required()
                        ->visible($is(RequirementType::Training)),
                    CheckboxList::make('rule_formats')->label(__('partners.admin.requirements.rule_formats'))
                        ->options(self::formatOptions())->required()->columns(4)->default(['pdf', 'jpeg', 'png'])
                        ->visible($is(RequirementType::Document)),
                    TextInput::make('rule_max_mb')->label(__('partners.admin.requirements.rule_max_mb'))
                        ->integer()->minValue(1)->maxValue(10)->required()->default(5)
                        ->visible($is(RequirementType::Document)),
                    Select::make('rule_check')->label(__('partners.admin.requirements.rule_check'))->native()
                        ->options(self::checkOptions())->required()
                        ->visible($is(RequirementType::Check)),
                    CheckboxList::make('rule_fallback_formats')->label(__('partners.admin.requirements.rule_fallback_formats'))
                        ->options(self::formatOptions())->required()->columns(4)->default(['pdf', 'jpeg', 'png'])
                        ->visible($is(RequirementType::Check)),
                    TextInput::make('rule_fallback_max_mb')->label(__('partners.admin.requirements.rule_fallback_max_mb'))
                        ->integer()->minValue(1)->maxValue(10)->required()->default(5)
                        ->visible($is(RequirementType::Check)),
                    TextInput::make('rule_min')->label(__('partners.admin.requirements.rule_min'))
                        ->integer()->minValue(1)->maxValue(1000)->required()->default(1)
                        ->visible($is(RequirementType::Locations, RequirementType::Offer)),
                    Toggle::make('rule_needs_logo')->label(__('partners.admin.requirements.rule_needs_logo'))->default(true)
                        ->visible($is(RequirementType::Brand)),
                ]),

            Section::make(__('partners.admin.requirements.texts'))
                ->description(__('partners.admin.requirements.texts_hint'))
                ->columnSpanFull()
                ->schema(self::textFields()),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('partners.admin.requirements.requirement_one'))
            ->pluralModelLabel(__('partners.admin.requirements.requirements'))
            ->emptyStateHeading(__('partners.admin.requirements.none'))
            ->columns([
                TextColumn::make('sort')->label(__('partners.admin.requirements.sort')),
                TextColumn::make('label')->label(__('partners.admin.requirements.label'))->wrap()
                    ->state(fn (Requirement $record): string => ResolvedRequirement::textFor($record->key, $record->label, 'label'))
                    ->description(fn (Requirement $record): string => $record->key),
                TextColumn::make('group')->label(__('partners.admin.requirements.group'))
                    ->formatStateUsing(fn (RequirementGroup $state): string => $state->label()),
                TextColumn::make('type')->label(__('partners.admin.requirements.type'))
                    ->formatStateUsing(fn (RequirementType $state): string => $state->label()),
                IconColumn::make('blocking')->label(__('partners.admin.requirements.blocking'))->boolean(),
                IconColumn::make('expires')->label(__('partners.admin.requirements.expires'))->boolean(),
                TextColumn::make('retired_at')->label(__('partners.admin.requirements.status'))->badge()->color('gray')
                    ->formatStateUsing(fn (): string => __('partners.admin.requirements.retired')),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label(__('partners.admin.requirements.add'))
                    ->modalHeading(__('partners.admin.requirements.add'))
                    ->modalWidth(Width::ThreeExtraLarge)
                    ->using(fn (array $data): Requirement => $this->save(null, $data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth(Width::ThreeExtraLarge)
                    ->visible(fn (Requirement $record): bool => $record->retired_at === null)
                    ->mutateRecordDataUsing(fn (array $data, Requirement $record): array => self::formState($record))
                    ->using(fn (Requirement $record, array $data): Requirement => $this->save($record, $data)),
                Action::make('retire')
                    ->label(__('partners.admin.requirements.retire'))
                    ->color('danger')
                    ->visible(fn (Requirement $record): bool => $record->retired_at === null)
                    ->requiresConfirmation()
                    ->modalHeading(__('partners.admin.requirements.retire_heading'))
                    ->modalDescription(fn (Requirement $record): string => __('partners.admin.requirements.retire_effect', [
                        'label' => ResolvedRequirement::textFor($record->key, $record->label, 'label'),
                    ]))
                    ->modalSubmitActionLabel(__('partners.admin.requirements.retire'))
                    ->action(function (Requirement $record): void {
                        app(RetireRequirement::class)->handle(RequirementSetResource::actor(), $record);

                        Notification::make()->success()
                            ->title(__('partners.admin.requirements.retired_done', ['label' => ResolvedRequirement::textFor($record->key, $record->label, 'label')]))
                            ->send();
                    }),
            ]);
    }

    /**
     * The form state of a saved requirement: its columns, texts and rules fields.
     *
     * @return array<string, mixed>
     */
    public static function formState(Requirement $requirement): array
    {
        $state = [
            'key' => $requirement->key,
            'type' => $requirement->type->value,
            'group' => $requirement->group->value,
            'minutes' => $requirement->minutes,
            'sort' => $requirement->sort,
            'help_key' => $requirement->help_key,
            'blocking' => $requirement->blocking,
            'waivable' => $requirement->waivable,
            'auto_pass' => $requirement->auto_pass,
            'expires' => $requirement->expires,
            'label' => [],
            'why' => [],
        ];
        foreach (Catalogue::locales() as $locale) {
            $state['label'][$locale] = $requirement->label[$locale] ?? null;
            $state['why'][$locale] = $requirement->why[$locale] ?? null;
        }

        $rules = $requirement->rules;
        $list = fn (mixed $values): array => array_values(array_map('strval', is_array($values) ? $values : []));
        $fields = array_values(array_filter(is_array($rules['fields'] ?? null) ? $rules['fields'] : [], is_array(...)));

        return [...$state, ...match ($requirement->type) {
            RequirementType::Field => [
                'rule_fields' => array_map(fn (array $f): string => (string) ($f['field'] ?? ''), $fields),
                'rule_required' => array_values(array_map(
                    fn (array $f): string => (string) ($f['field'] ?? ''),
                    array_filter($fields, fn (array $f): bool => ($f['required'] ?? false) === true),
                )),
            ],
            RequirementType::Question => [
                'rule_kind' => $rules['kind'] ?? 'text',
                'rule_max' => $rules['max'] ?? null,
                'rule_options' => implode("\n", $list($rules['options'] ?? [])),
            ],
            RequirementType::Training => ['rule_url' => $rules['url'] ?? null],
            RequirementType::Document => ['rule_formats' => $list($rules['formats'] ?? []), 'rule_max_mb' => $rules['max_mb'] ?? null],
            RequirementType::Check => [
                'rule_check' => $rules['check'] ?? null,
                'rule_fallback_formats' => $list($rules['fallback_formats'] ?? []),
                'rule_fallback_max_mb' => $rules['fallback_max_mb'] ?? null,
            ],
            RequirementType::Locations, RequirementType::Offer => ['rule_min' => $rules['min'] ?? 1],
            RequirementType::Brand => ['rule_needs_logo' => ($rules['needs_logo'] ?? false) === true],
            RequirementType::BankAccount, RequirementType::Agreement, RequirementType::Team => [],
        }];
    }

    /**
     * The rules for a type from the form's rules fields (RequirementRules checks them).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function rulesFrom(RequirementType $type, array $data): array
    {
        $list = fn (string $name): array => array_values(array_map('strval', is_array($data[$name] ?? null) ? $data[$name] : []));
        $int = fn (string $name): mixed => is_numeric($data[$name] ?? null) ? (int) $data[$name] : ($data[$name] ?? null);

        return match ($type) {
            RequirementType::Field => (function () use ($list): array {
                $chosen = $list('rule_fields');
                $required = $list('rule_required');
                $fields = [];
                foreach (PartnerField::cases() as $field) {
                    if (in_array($field->value, $chosen, true)) {
                        $fields[] = ['field' => $field->value, 'required' => in_array($field->value, $required, true)];
                    }
                }

                return ['fields' => $fields];
            })(),
            RequirementType::Question => array_filter([
                'kind' => $data['rule_kind'] ?? null,
                'options' => ($data['rule_kind'] ?? null) === 'select'
                    ? array_values(array_filter(array_map('trim', preg_split('/\R/', is_string($data['rule_options'] ?? null) ? $data['rule_options'] : '') ?: []), fn (string $line): bool => $line !== ''))
                    : null,
                'max' => ($data['rule_kind'] ?? null) === 'text' && ($data['rule_max'] ?? null) !== null && $data['rule_max'] !== '' ? $int('rule_max') : null,
            ], fn (mixed $value): bool => $value !== null),
            RequirementType::Training => ['url' => $data['rule_url'] ?? null],
            RequirementType::Document => ['formats' => $list('rule_formats'), 'max_mb' => $int('rule_max_mb')],
            RequirementType::Check => [
                'check' => $data['rule_check'] ?? null,
                'fallback_formats' => $list('rule_fallback_formats'),
                'fallback_max_mb' => $int('rule_fallback_max_mb'),
            ],
            RequirementType::BankAccount, RequirementType::Team => [],
            RequirementType::Brand => ['needs_logo' => (bool) ($data['rule_needs_logo'] ?? false)],
            RequirementType::Locations, RequirementType::Offer => ['min' => $int('rule_min')],
            RequirementType::Agreement => ['agreement_type' => RequirementRules::AGREEMENT_TYPES[0]],
        };
    }

    /**
     * Saves through SaveRequirement; its errors land on the form fields.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function save(?Requirement $requirement, array $data): Requirement
    {
        $set = $this->getOwnerRecord();
        abort_unless($set instanceof RequirementSet, 404);

        $type = $requirement !== null ? $requirement->type : self::typeOf($data['type'] ?? null);
        if ($type === null) {
            throw ValidationException::withMessages([self::errorKey('type') => __('partners.admin.requirements.type_required')]);
        }
        $group = RequirementGroup::tryFrom(is_string($data['group'] ?? null) ? $data['group'] : '') ?? RequirementGroup::Business;
        $helpKey = $data['help_key'] ?? null;

        try {
            return app(SaveRequirement::class)->handle(RequirementSetResource::actor(), $set, $requirement, new RequirementData(
                key: $requirement !== null ? $requirement->key : (is_string($data['key'] ?? null) ? trim($data['key']) : ''),
                group: $group,
                type: $type,
                label: self::texts($data['label'] ?? []),
                why: self::texts($data['why'] ?? []),
                minutes: is_numeric($data['minutes'] ?? null) ? (int) $data['minutes'] : 0,
                blocking: (bool) ($data['blocking'] ?? false),
                waivable: (bool) ($data['waivable'] ?? false),
                autoPass: $type === RequirementType::Check && (bool) ($data['auto_pass'] ?? false),
                expires: $type === RequirementType::Document && (bool) ($data['expires'] ?? false),
                helpKey: is_string($helpKey) ? $helpKey : null,
                rules: self::rulesFrom($type, $data),
                sort: is_numeric($data['sort'] ?? null) ? (int) $data['sort'] : 0,
            ));
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->errors() as $key => $errors) {
                $field = match (true) {
                    $key === 'rules' => self::RULES_FIELD[$type->value],
                    $key === 'label', $key === 'why' => $key.'.en',
                    default => $key,
                };
                $messages[self::errorKey($field)] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * Label and why inputs for each language: English label required unless the
     * key has a built-in line.
     *
     * @return list<\Filament\Schemas\Components\Component|\Filament\Forms\Components\Field>
     */
    private static function textFields(): array
    {
        $fields = [];
        foreach (Catalogue::locales() as $locale) {
            $language = __('core.locales.'.$locale);
            $english = $locale === 'en';
            $fields[] = TextInput::make("label.{$locale}")
                ->label(__('partners.admin.requirements.label_in', ['language' => $language]))
                ->maxLength(SaveRequirement::LABEL_MAX)
                ->required(fn (Get $get): bool => $english && self::defaultLine($get('key'), 'label') === null)
                ->placeholder(fn (Get $get): ?string => $english ? self::defaultLine($get('key'), 'label') : null)
                ->helperText(fn (Get $get): ?string => $english && self::defaultLine($get('key'), 'label') !== null
                    ? (string) __('partners.admin.requirements.default_text') : null);
            $fields[] = Textarea::make("why.{$locale}")
                ->label(__('partners.admin.requirements.why_in', ['language' => $language]))
                ->maxLength(SaveRequirement::WHY_MAX)->rows(2)
                ->placeholder(fn (Get $get): ?string => $english ? self::defaultLine($get('key'), 'why') : null);
        }

        return $fields;
    }

    private static function defaultLine(mixed $key, string $part): ?string
    {
        return is_string($key) && preg_match(Requirement::KEY_PATTERN, $key) === 1 ? ResolvedRequirement::defaultLine($key, $part) : null;
    }

    /**
     * @return array<string, string>
     */
    private static function texts(mixed $texts): array
    {
        $clean = [];
        foreach (is_array($texts) ? $texts : [] as $locale => $text) {
            if (is_string($locale) && in_array($locale, Catalogue::locales(), true) && is_string($text) && trim($text) !== '') {
                $clean[$locale] = $text;
            }
        }

        return $clean;
    }

    private static function errorKey(string $field): string
    {
        return 'mountedActions.0.data.'.$field;
    }

    private static function typeOf(mixed $state): ?RequirementType
    {
        return $state instanceof RequirementType ? $state : (is_string($state) ? RequirementType::tryFrom($state) : null);
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        $options = [];
        foreach (RequirementType::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function groupOptions(): array
    {
        $options = [];
        foreach (RequirementGroup::cases() as $group) {
            $options[$group->value] = $group->label();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function fieldOptions(): array
    {
        $options = [];
        foreach (PartnerField::cases() as $field) {
            $options[$field->value] = __('partners.admin.requirements.fields.'.$field->value);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function kindOptions(): array
    {
        $options = [];
        foreach (RequirementRules::QUESTION_KINDS as $kind) {
            $options[$kind] = __('partners.admin.requirements.kinds.'.$kind);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function formatOptions(): array
    {
        $options = [];
        foreach (RequirementRules::FORMATS as $format) {
            $options[$format] = __('partners.admin.requirements.formats.'.$format);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function checkOptions(): array
    {
        $options = [];
        foreach (CheckType::cases() as $check) {
            $options[$check->value] = __('partners.admin.requirements.checks.'.$check->value);
        }

        return $options;
    }
}
