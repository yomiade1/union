<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Pages;

use Carbon\CarbonImmutable;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use LogicException;
use Modules\Core\Media\Media;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\AcknowledgeTraining;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SaveRequirementAnswer;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Http\Controllers\Partner\DocumentController;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Support\DocumentFile;
use Modules\Partners\Support\PartnerAccess;

/**
 * One setup checklist task (S4.11, PTR-01) at /partner/{ulid}/tasks/{key}:
 * field, question and training tasks, where every input saves when the person
 * leaves it (live on blur) and Save saves them all, so a partner can stop and
 * carry on from any device; and document tasks (S4.12), a native multipart
 * form posted to DocumentController (no Livewire upload, ADR-033). 404 unless the key is an applying task of the current
 * partner with a page here; read-only once the partner is not editable. Needs
 * partners.business.manage at the partner.
 *
 * @property-read Schema $form
 */
final class Task extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.task';

    /** Task types with a page here; documents, checks and the rest add theirs in later slices. */
    public const array TYPES = [RequirementType::Field, RequirementType::Question, RequirementType::Training, RequirementType::Document];

    protected static ?string $slug = 'tasks/{key}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'partners::panels.partner.task';

    #[Locked]
    public string $key = '';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var list<string> Inputs saved since the page opened, shown as "Saved". */
    public array $saved = [];

    /** Read out by the polite status region after a save. */
    public string $announcement = '';

    /** @var array{requirement: ResolvedRequirement, row: PartnerRequirement}|null */
    private ?array $resolved = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, SaveBusinessField::PERMISSION, $tenant);
    }

    /**
     * The task page of a partner's task.
     */
    public static function urlFor(Partner $partner, string $key): string
    {
        return self::getUrl(['key' => $key], panel: 'partner', tenant: $partner);
    }

    public function mount(string $key): void
    {
        $this->key = $key;
        // A document task has no Livewire form: filling one would clear the upload errors flashed by DocumentController.
        if ($this->requirement()->type !== RequirementType::Document) {
            $this->form->fill($this->initialState());
        }
    }

    public function getTitle(): string
    {
        return $this->requirement()->label();
    }

    public function getSubheading(): ?string
    {
        $why = $this->requirement()->why();

        return $why === '' ? null : $why;
    }

    public function form(Schema $schema): Schema
    {
        $requirement = $this->requirement();

        return $schema
            ->components(match ($requirement->type) {
                RequirementType::Field => $this->fieldInputs($requirement),
                RequirementType::Question => [$this->questionInput($requirement)],
                RequirementType::Training => [$this->trainingInput()],
                default => [],
            })
            ->statePath('data');
    }

    /**
     * Saves every input (the Save button).
     */
    public function save(): void
    {
        $requirement = $this->requirement();
        if (! $this->editable()) {
            return;
        }

        $ok = match ($requirement->type) {
            RequirementType::Field => array_reduce(
                $this->editableFields($requirement),
                fn (bool $carry, PartnerField $field): bool => $this->saveField($field, $this->data[$field->value] ?? null) && $carry,
                true,
            ),
            RequirementType::Question => $this->saveAnswer($this->data['answer'] ?? null),
            RequirementType::Training => ($this->data['read'] ?? false) !== true || $this->acknowledge(),
            default => false,
        };

        if ($ok) {
            Notification::make()->success()->title(__('partners.task.saved'))->send();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $requirement = $this->requirement();
        $partner = $this->partner();
        $fixed = [];
        if ($requirement->type === RequirementType::Field) {
            foreach ($this->fieldsOf($requirement) as [$field]) {
                if (! SaveBusinessField::editable($field)) {
                    $value = $partner->getAttribute($field->value);
                    $fixed[] = [
                        'label' => __('partners.task.fields.'.$field->value),
                        'value' => is_string($value) && $value !== '' ? $value : null,
                        'change' => __($field === PartnerField::CacNo ? 'partners.task.change_cac' : 'partners.task.change_tin'),
                        'url' => $this->taskUrlFor($field === PartnerField::CacNo ? 'cac' : 'tax_number'),
                    ];
                }
            }
        }

        $url = $requirement->rules['url'] ?? null;

        return [
            'minutes' => $requirement->minutes,
            'editable' => $this->editable(),
            'fixed' => $fixed,
            'trainingUrl' => $requirement->type === RequirementType::Training && is_string($url) ? $url : null,
            'document' => $requirement->type === RequirementType::Document ? $this->documentData($requirement, $partner) : null,
            'backUrl' => Home::getUrl(panel: 'partner', tenant: $partner),
        ];
    }

    /**
     * What the document form and the file on file need (S4.12).
     *
     * @return array<string, mixed>
     */
    private function documentData(ResolvedRequirement $requirement, Partner $partner): array
    {
        $row = $this->row();
        [$formats, $maxMb] = UploadPartnerDocument::limits($requirement, $row);
        $media = $row->media_id === null ? null : Media::query()->find($row->media_id);
        $bag = session('errors');
        $lagos = 'Africa/Lagos';

        return [
            'action' => route('filament.partner.partners.documents.store', ['tenant' => $partner->ulid, 'key' => $row->requirement_key]),
            'accept' => DocumentFile::accept($formats),
            'hint' => __('partners.documents.hint', ['types' => DocumentFile::typeNames($formats), 'mb' => $maxMb]),
            'expires' => $requirement->expires,
            // Uploads stay open for live partners, who replace expiring documents.
            'open' => $partner->isEditable() || $partner->isLive(),
            'uploadedOn' => $media?->created_at?->setTimezone($lagos)->format('j M Y'),
            'expiresOn' => $media === null ? null : $row->expires_at?->format('j M Y'),
            'downloadUrl' => $media === null ? null : DocumentController::url($partner, $row),
            'problems' => $bag instanceof ViewErrorBag ? $bag->getBag('default') : new MessageBag,
            'old' => old('expires_on'),
            'min' => CarbonImmutable::today($lagos)->addDay()->toDateString(),
        ];
    }

    /**
     * @return list<Field>
     */
    private function fieldInputs(ResolvedRequirement $requirement): array
    {
        $inputs = [];
        foreach ($this->fieldsOf($requirement) as [$field, $required]) {
            if (! SaveBusinessField::editable($field)) {
                continue;
            }
            $input = match ($field) {
                PartnerField::OwnerRole => Select::make($field->value)->native()
                    ->placeholder(__('partners.task.choose'))
                    ->options(array_combine(SaveBusinessField::OWNER_ROLES, array_map(fn (string $role): string => __('partners.task.roles.'.$role), SaveBusinessField::OWNER_ROLES))),
                PartnerField::Website => TextInput::make($field->value)->inputMode('url')->autocomplete('url')->maxLength(255),
                PartnerField::LegalName => TextInput::make($field->value)->autocomplete('organization')->maxLength(200),
                PartnerField::TradingName => TextInput::make($field->value)->autocomplete('organization')->maxLength(150),
                default => TextInput::make($field->value)->autocomplete('name')->maxLength(150),
            };
            $input->label(__('partners.task.fields.'.$field->value))
                ->markAsRequired($required)
                ->hint(fn (): ?string => in_array($field->value, $this->saved, true) ? (string) __('partners.task.saved') : null)
                ->hintColor('success');
            $inputs[] = $this->live($input, fn (mixed $state): bool => $this->saveField($field, $state));
        }

        return $inputs;
    }

    private function questionInput(ResolvedRequirement $requirement): Field
    {
        $kind = $requirement->rules['kind'] ?? 'text';
        $choices = SaveRequirementAnswer::choices($requirement);
        $input = match ($kind) {
            'yes_no' => Radio::make('answer')->options(['yes' => __('partners.task.yes'), 'no' => __('partners.task.no')]),
            'select' => Select::make('answer')->native()->placeholder(__('partners.task.choose'))->options(array_combine($choices, $choices)),
            default => Textarea::make('answer')->rows(5)
                ->maxLength(SaveRequirementAnswer::max($requirement))
                ->helperText(fn (): string => __('partners.task.answer_max', [
                    'max' => SaveRequirementAnswer::max($requirement),
                    'count' => mb_strlen(is_string($this->data['answer'] ?? null) ? $this->data['answer'] : ''),
                ])),
        };
        $input->label(__('partners.task.answer'))
            ->markAsRequired($requirement->blocking)
            ->hint(fn (): ?string => in_array('answer', $this->saved, true) ? (string) __('partners.task.saved') : null)
            ->hintColor('success');

        return $this->live($input, fn (mixed $state): bool => $this->saveAnswer($state), onBlur: $kind !== 'yes_no');
    }

    private function trainingInput(): Field
    {
        $input = Checkbox::make('read')->label(__('partners.task.read'))
            ->disabled(fn (): bool => ! $this->editable() || $this->row()->status->isDone());

        return $this->live($input, fn (mixed $state): bool => $state !== true || $this->acknowledge(), onBlur: false);
    }

    /**
     * Saves on blur (or on change) while the partner is editable; read-only otherwise.
     *
     * @param  Closure(mixed): bool  $save
     */
    private function live(Field $input, Closure $save, bool $onBlur = true): Field
    {
        if (! $this->editable()) {
            return $input->disabled();
        }

        return $input->live(onBlur: $onBlur)->afterStateUpdated(function (mixed $state) use ($save): void {
            $save($state);
        });
    }

    private function saveField(PartnerField $field, mixed $state): bool
    {
        return $this->attempt($field->value, __('partners.task.fields.'.$field->value), function () use ($field, $state): void {
            app(SaveBusinessField::class)->handle($this->actor(), $this->partner(), $field, is_scalar($state) ? (string) $state : null);
        });
    }

    private function saveAnswer(mixed $state): bool
    {
        return $this->attempt('answer', __('partners.task.answer'), function () use ($state): void {
            app(SaveRequirementAnswer::class)->handle($this->actor(), $this->row(), is_scalar($state) ? (string) $state : '');
        });
    }

    private function acknowledge(): bool
    {
        return $this->attempt('read', __('partners.task.read'), function (): void {
            app(AcknowledgeTraining::class)->handle($this->actor(), $this->row());
        });
    }

    /**
     * Runs a save, showing its message on the input when it is refused.
     *
     * @param  Closure(): void  $save
     */
    private function attempt(string $name, string $label, Closure $save): bool
    {
        $path = 'data.'.$name;
        try {
            $save();
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            Notification::make()->danger()->title(__('partners.task.read_only'))->send();

            return false;
        } catch (ValidationException $e) {
            $this->saved = array_values(array_diff($this->saved, [$name]));
            $this->addError($path, (string) collect($e->errors())->flatten()->first());

            return false;
        }

        $this->resetErrorBag($path);
        $this->saved = array_values(array_unique([...$this->saved, $name]));
        $this->announcement = __('partners.task.saved_field', ['field' => $label]);
        $this->resolved = null;

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function initialState(): array
    {
        $requirement = $this->requirement();

        return match ($requirement->type) {
            RequirementType::Field => array_combine(
                array_map(fn (PartnerField $field): string => $field->value, $this->editableFields($requirement)),
                array_map(fn (PartnerField $field): mixed => $this->partner()->getAttribute($field->value), $this->editableFields($requirement)),
            ),
            RequirementType::Question => ['answer' => $this->row()->value['answer'] ?? null],
            RequirementType::Training => ['read' => $this->row()->status->isDone()],
            default => [],
        };
    }

    /**
     * The fields a field requirement asks for, with whether each is required.
     *
     * @return list<array{0: PartnerField, 1: bool}>
     */
    private function fieldsOf(ResolvedRequirement $requirement): array
    {
        $fields = [];
        foreach (is_array($requirement->rules['fields'] ?? null) ? $requirement->rules['fields'] : [] as $item) {
            $field = is_array($item) ? PartnerField::tryFrom((string) ($item['field'] ?? '')) : null;
            if ($field !== null) {
                $fields[] = [$field, ($item['required'] ?? false) === true];
            }
        }

        return $fields;
    }

    /**
     * @return list<PartnerField>
     */
    private function editableFields(ResolvedRequirement $requirement): array
    {
        return array_values(array_filter(
            array_map(fn (array $pair): PartnerField => $pair[0], $this->fieldsOf($requirement)),
            fn (PartnerField $field): bool => SaveBusinessField::editable($field),
        ));
    }

    /**
     * The page of another task of this partner when it applies, else null.
     */
    private function taskUrlFor(string $key): ?string
    {
        $applies = PartnerRequirement::query()->where('partner_id', $this->partner()->id)
            ->where('requirement_key', $key)->where('applies', true)->exists();

        return $applies ? self::urlFor($this->partner(), $key) : null;
    }

    private function editable(): bool
    {
        return $this->partner()->isEditable();
    }

    private function requirement(): ResolvedRequirement
    {
        return $this->resolve()['requirement'];
    }

    private function row(): PartnerRequirement
    {
        return $this->resolve()['row'];
    }

    /**
     * The task's requirement and row, or 404.
     *
     * @return array{requirement: ResolvedRequirement, row: PartnerRequirement}
     */
    private function resolve(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $partner = $this->partner();
        $row = PartnerRequirement::query()
            ->where('partner_id', $partner->id)
            ->where('requirement_key', $this->key)
            ->where('applies', true)
            ->first();
        abort_unless($row instanceof PartnerRequirement, 404);

        foreach (app(RequirementResolver::class)->for($partner) as $requirement) {
            if ($requirement->key === $this->key && in_array($requirement->type, self::TYPES, true)) {
                return $this->resolved = ['requirement' => $requirement, 'row' => $row];
            }
        }

        abort(404);
    }

    private function partner(): Partner
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Partner, 404);

        return $tenant;
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
