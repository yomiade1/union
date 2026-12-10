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
use Modules\Partners\Actions\CheckIdentityNumber;
use Modules\Partners\Actions\CheckTaxNumber;
use Modules\Partners\Actions\ConfirmCacLookup;
use Modules\Partners\Actions\LookUpCac;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SaveRequirementAnswer;
use Modules\Partners\Actions\SwitchToUpload;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Actions\WithdrawChangeRequest;
use Modules\Partners\Changes\ChangeRules;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Checks\CheckTasks;
use Modules\Partners\Data\CacCorrection;
use Modules\Partners\Data\ChangeItem;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Http\Controllers\Partner\DocumentController;
use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\ReviewRequest;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Support\DocumentFile;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\TaxNumber;
use Throwable;

/**
 * One setup checklist task (S4.11, PTR-01) at /partner/{ulid}/tasks/{key}:
 * field, question and training tasks, where every input saves when the person
 * leaves it (live on blur) and Save saves them all, so a partner can stop and
 * carry on from any device; and document tasks (S4.12), a native multipart
 * form posted to DocumentController (no Livewire upload, ADR-033); and check
 * tasks (S4.16): CAC lookup with confirm or correct, tax number and NIN
 * checks, and the upload form once a check falls back. 404 unless the key is an applying task of the current
 * partner with a page here; read-only once the partner is not editable. Needs
 * partners.business.manage at the partner.
 *
 * @property-read Schema $form
 */
final class Task extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.task';

    /** Task types with a page here; brands, locations and the rest add theirs in later slices. */
    public const array TYPES = [RequirementType::Field, RequirementType::Question, RequirementType::Training, RequirementType::Document, RequirementType::Check];

    /** Check tasks with a page here (rules.check); bank accounts have their own task type (S4.17). */
    public const array CHECKS = [CheckType::Cac, CheckType::Tin, CheckType::Nin];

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

    /** CAC task (S4.16): the registration type and number typed. */
    public string $cacType = 'rc';

    public string $cacNumber = '';

    /** CAC task: whether the correction inputs are open, and their values. */
    public bool $correcting = false;

    public string $correctLegalName = '';

    public string $correctAddress = '';

    public string $correctRegisteredOn = '';

    /** Tax number task: the number typed (never filled from the partner: it is shown masked). */
    public string $tin = '';

    /** NIN task: the number typed, cleared after the check (never kept). */
    public string $nin = '';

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
        // Document and check tasks have no Filament form: filling one would clear the upload errors flashed by
        // DocumentController (a check task in fallback shows the upload form).
        $type = $this->requirement()->type;
        if ($type === RequirementType::Check) {
            $partner = $this->partner();
            $this->cacType = $partner->cac_type->value ?? CacType::Rc->value;
            $this->cacNumber = $partner->cac_no ?? '';
        } elseif ($type !== RequirementType::Document) {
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
                    // Once live, the check tasks are read-only: the CAC and tax numbers change through our team (S5.07).
                    $fixed[] = [
                        'label' => __('partners.task.fields.'.$field->value),
                        'value' => is_string($value) && $value !== '' ? $value : null,
                        'change' => $partner->isLive() ? __('partners.changes.contact_us')
                            : __($field === PartnerField::CacNo ? 'partners.task.change_cac' : 'partners.task.change_tin'),
                        'url' => $partner->isLive() ? null : $this->taskUrlFor($field === PartnerField::CacNo ? 'cac' : 'tax_number'),
                    ];
                }
            }
        }

        $url = $requirement->rules['url'] ?? null;

        return [
            'minutes' => $requirement->minutes,
            'editable' => $this->editable(),
            'fixed' => $fixed,
            'pending' => $requirement->type === RequirementType::Field ? array_map(
                fn (string $key, string $value): string => __('partners.changes.sent_item', ['field' => __('partners.task.fields.'.$key), 'value' => $value]),
                array_keys($this->pendingChanges()), $this->pendingChanges(),
            ) : [],
            'trainingUrl' => $requirement->type === RequirementType::Training && is_string($url) ? $url : null,
            'document' => $requirement->type === RequirementType::Document || ($requirement->type === RequirementType::Check && $this->row()->fallback)
                ? $this->documentData($requirement, $partner) : null,
            'check' => $requirement->type === RequirementType::Check ? $this->checkData($requirement, $partner) : null,
            'backUrl' => Home::getUrl(panel: 'partner', tenant: $partner),
        ];
    }

    /**
     * Looks up the CAC number typed (S4.16).
     */
    public function lookUp(): void
    {
        $type = CacType::tryFrom($this->cacType) ?? CacType::Rc;
        $this->correcting = false;
        $this->checkAction(['number' => 'cacNumber'], function () use ($type): void {
            app(LookUpCac::class)->handle($this->actor(), $this->partner(), $type, $this->cacNumber);
        });
        $this->cacNumber = $this->partner()->cac_no ?? $this->cacNumber;
    }

    /**
     * "This is right": saves what the lookup found.
     */
    public function confirmLookup(): void
    {
        $check = $this->currentCheck();
        if ($check === null) {
            return;
        }
        if ($this->checkAction([], fn () => app(ConfirmCacLookup::class)->handle($this->actor(), $this->row(), $check, null))) {
            Notification::make()->success()->title(__('partners.cac.confirmed'))->send();
        }
    }

    /**
     * "Something is wrong": opens the correction inputs, filled with what the lookup found.
     */
    public function startCorrection(): void
    {
        $check = $this->currentCheck();
        if ($check === null) {
            return;
        }
        $found = ConfirmCacLookup::found($check);
        $this->correctLegalName = $found['legal_name'] ?? '';
        $this->correctAddress = $found['address'] ?? '';
        $this->correctRegisteredOn = $found['registered_on'] ?? '';
        $this->correcting = true;
    }

    public function cancelCorrection(): void
    {
        $this->correcting = false;
        $this->resetErrorBag();
    }

    /**
     * Saves the corrected details (flags the partner for review).
     */
    public function confirmCorrection(): void
    {
        $check = $this->currentCheck();
        if ($check === null) {
            return;
        }
        try {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->correctRegisteredOn) === 1
                ? CarbonImmutable::createFromFormat('!Y-m-d', $this->correctRegisteredOn) : null;
        } catch (Throwable) {
            $date = null;
        }
        $correction = new CacCorrection($this->correctLegalName, $this->correctAddress, $date instanceof CarbonImmutable ? $date : null);
        $map = ['legal_name' => 'correctLegalName', 'address' => 'correctAddress', 'registered_on' => 'correctRegisteredOn'];
        if ($this->checkAction($map, fn () => app(ConfirmCacLookup::class)->handle($this->actor(), $this->row(), $check, $correction))) {
            $this->correcting = false;
            Notification::make()->success()->title(__('partners.cac.confirmed'))->send();
        }
    }

    /**
     * Checks the tax number typed (S4.16).
     */
    public function checkTin(): void
    {
        if ($this->checkAction(['tin' => 'tin'], fn () => app(CheckTaxNumber::class)->handle($this->actor(), $this->row(), $this->tin))) {
            $this->tin = '';
        }
    }

    /**
     * Checks the NIN typed; the number is not kept (S4.16).
     */
    public function checkNin(): void
    {
        $this->checkAction(['nin' => 'nin'], fn () => app(CheckIdentityNumber::class)->handle($this->actor(), $this->row(), $this->nin));
        $this->nin = '';
    }

    /**
     * "Upload your certificate instead".
     */
    public function useUpload(): void
    {
        if (! $this->editable() || $this->requirement()->type !== RequirementType::Check) {
            return;
        }
        app(SwitchToUpload::class)->handle($this->row(), 'chosen');
        $this->resolved = null;
    }

    /**
     * Runs a check task action, showing a refusal on the input it names ($map: action key => property).
     *
     * @param  array<string, string>  $map
     * @param  Closure(): mixed  $action
     */
    private function checkAction(array $map, Closure $action): bool
    {
        $this->resetErrorBag();
        if (! $this->editable()) {
            Notification::make()->danger()->title(__('partners.task.read_only'))->send();

            return false;
        }

        try {
            $action();
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            Notification::make()->danger()->title(__('partners.task.read_only'))->send();

            return false;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($map[$key] ?? $key, (string) ($messages[0] ?? ''));
            }

            return false;
        } finally {
            // The actions save a fresh copy of the partner: reload the tenant so the page shows what they saved.
            $this->partner()->refresh();
            $this->resolved = null;
        }

        return true;
    }

    /**
     * The check linked to this task, when there is one.
     */
    private function currentCheck(): ?PartnerCheck
    {
        $id = $this->row()->check_id;

        return $id === null ? null : PartnerCheck::query()->whereKey($id)->where('partner_id', $this->partner()->id)->first();
    }

    private static function checkTypeOf(ResolvedRequirement $requirement): ?CheckType
    {
        $type = CheckType::tryFrom((string) ($requirement->rules['check'] ?? ''));

        return in_array($type, self::CHECKS, true) ? $type : null;
    }

    /**
     * What a check task page shows (S4.16).
     *
     * @return array<string, mixed>
     */
    private function checkData(ResolvedRequirement $requirement, Partner $partner): array
    {
        $row = $this->row();
        $check = $this->currentCheck();
        $type = self::checkTypeOf($requirement);
        $found = $check !== null && $check->status === CheckStatus::Found;

        $data = [
            'kind' => $type?->value,
            'note' => $row->note,
            'fallback' => $row->fallback,
            'done' => $row->status->isDone(),
            'canUpload' => $this->editable() && ! $row->fallback,
        ];

        if ($type === CheckType::Cac) {
            $values = $found ? ConfirmCacLookup::found($check) : null;
            $data += [
                'types' => array_map(fn (CacType $t): array => ['value' => $t->value, 'label' => $t->label()], CacType::cases()),
                'awaiting' => $found && $row->status === RequirementStatus::Missing,
                'found' => $values === null ? null : [
                    'legal_name' => $values['legal_name'],
                    'address' => $values['address'],
                    'registered_on' => $values['registered_on'] === null ? null : CarbonImmutable::parse($values['registered_on'])->format('j M Y'),
                    'directors' => array_map(fn (array $d): string => $d['name'].' ('.__('partners.cac.roles.'.$d['role']).')', ConfirmCacLookup::directors($check)),
                ],
                'onFile' => $row->status->isDone() && $partner->cac_no !== null ? $partner->cac_no : null,
            ];
        } elseif ($type === CheckType::Tin) {
            $result = null;
            if ($found && $check->type === CheckType::Tin) {
                [$pass, $review] = CheckTaxNumber::thresholds();
                $score = $check->name_score ?? 0;
                $result = $score >= $pass ? 'match' : ($score >= $review ? 'close' : 'no_match');
            }
            $data += [
                'needsLegalName' => blank($partner->legal_name),
                'legalNameUrl' => $this->taskUrlFor('business_details'),
                'onFile' => is_string($partner->tin) && $partner->tin !== '' ? TaxNumber::mask($partner->tin) : null,
                'result' => $result,
            ];
        }

        return $data;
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
        $changes = $this->fieldChanges();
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
            if ($field === PartnerField::OwnerName && CheckTasks::ninLocks($this->partner())) {
                // Fixed once a NIN check has been answered (M4 close review); staff can reset it.
                $input->disabled()->helperText(__('partners.task.errors.owner_name_locked'));
            }
            $input->label(__('partners.task.fields.'.$field->value))
                ->markAsRequired($required)
                ->hint(fn (): ?string => in_array($field->value, $this->saved, true) ? (string) __('partners.task.saved') : null)
                ->hintColor('success');
            if (isset($changes[$field->value])) {
                // The reviewer's note above the control while the change request is open (S5.06).
                $input->belowLabel(__('partners.review.change_note', ['note' => $changes[$field->value]]));
            }
            // A live partner's change waiting for staff (S5.07).
            if (! ($field === PartnerField::OwnerName && CheckTasks::ninLocks($this->partner()))) {
                $input->helperText(fn (): ?string => isset($this->pendingChanges()[$field->value])
                    ? (string) __('partners.changes.sent', ['value' => $this->pendingChanges()[$field->value]]) : null);
            }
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

    /**
     * The notes of the partner's open change requests on business fields, by field (S5.06).
     *
     * @return array<string, string>
     */
    private function fieldChanges(): array
    {
        $partner = $this->partner();
        if ($partner->status !== PartnerStatus::ChangesRequested) {
            return [];
        }

        /** @var array<string, string> */
        return ReviewRequest::openFor($partner)->where('target', ChangeItem::FIELD)->pluck('note', 'key')->all();
    }

    /**
     * Editable before review, and for field tasks once live (S5.07: some fields then wait for a change request).
     */
    private function editable(): bool
    {
        $partner = $this->partner();

        return $partner->isEditable() || ($partner->isLive() && $this->requirement()->type === RequirementType::Field);
    }

    /**
     * Takes back the partner's pending change request (S5.07).
     */
    public function withdrawChange(): void
    {
        $request = ChangeRequest::pendingFor($this->partner());
        if ($request === null) {
            return;
        }
        try {
            app(WithdrawChangeRequest::class)->handle($this->actor(), $request);
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            return;
        }
        Notification::make()->success()->title(__('partners.changes.withdrawn'))->send();
    }

    /**
     * The fields of the partner's pending change request that this task holds: field value => value shown.
     *
     * @return array<string, string>
     */
    private function pendingChanges(): array
    {
        $partner = $this->partner();
        if (! $partner->isLive()) {
            return [];
        }
        $request = ChangeRequest::pendingFor($partner);
        if ($request === null) {
            return [];
        }
        $out = [];
        foreach ($this->fieldsOf($this->requirement()) as [$field]) {
            $item = $request->fields[ChangeRules::nameOf($field)] ?? null;
            if ($item !== null) {
                $out[$field->value] = $item['after'] ?? (string) __('partners.changes.cleared');
            }
        }

        return $out;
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
            if ($requirement->key === $this->key && in_array($requirement->type, self::TYPES, true)
                && ($requirement->type !== RequirementType::Check || self::checkTypeOf($requirement) !== null)) {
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
