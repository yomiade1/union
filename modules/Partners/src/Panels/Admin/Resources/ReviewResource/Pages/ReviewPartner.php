<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\AnswerReviewItem;
use Modules\Partners\Actions\ApprovePartner;
use Modules\Partners\Actions\DecideTask;
use Modules\Partners\Actions\RejectPartner;
use Modules\Partners\Actions\RequestChanges;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Contracts\PartnerDeals;
use Modules\Partners\Data\ChangeItem;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\RejectReason;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Enums\ReviewItemResult;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Http\Controllers\Admin\PartnerDocumentController;
use Modules\Partners\Models\BankAccount;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages\ViewPartner;
use Modules\Partners\Panels\Admin\Resources\ReviewResource;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Reviews\FieldOwners;
use Modules\Partners\Reviews\ReviewAccess;
use Modules\Partners\Reviews\TwoPersonRule;
use Modules\Partners\Scopes\PartnerScope;

/**
 * The reviewer workspace (S5.04, PTR-07, PARTNERS §5 Stage 5): one screen with
 * the partner's details, flags, checks, tasks (Pass and Needs a fix on tasks
 * waiting for a person), bank account, agreement, first deals, the review
 * checklist (pass or fail with a note, saved on change) and history. Approve
 * and Reject (S5.05; two-person when TwoPersonRule says so); Request changes
 * on exact tasks and fields (S5.06). Only the record's ulid
 * is in the Livewire snapshot, with the checklist answers being typed.
 */
final class ReviewPartner extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.review_workspace';

    protected static string $resource = ReviewResource::class;

    /** @var array<string, array{result: string, note: string}> */
    public array $answers = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);
        foreach ($this->review()->checklist as $key => $answer) {
            $this->answers[$key] = ['result' => (string) ($answer['result'] ?? ''), 'note' => (string) ($answer['note'] ?? '')];
        }
    }

    public function getTitle(): string
    {
        return $this->partner()->trading_name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('partners::panels.admin.review-workspace')->viewData(fn (): array => $this->viewData()),
        ]);
    }

    /**
     * Saves a checklist answer when its result or note changes (answers.{key}.result|note).
     */
    public function updatedAnswers(mixed $value, string $name): void
    {
        $key = explode('.', $name)[0];
        $answer = $this->answers[$key] ?? null;
        if ($answer === null) {
            return;
        }
        $this->resetErrorBag('answers.'.$key.'.note');
        try {
            app(AnswerReviewItem::class)->handle(PartnerResource::actor(), $this->review(), $key,
                ReviewItemResult::tryFrom($answer['result']), $answer['note']);
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            $this->addError('answers.'.$key.'.note', collect($e->errors())->flatten()->first());
        }
    }

    public function passTaskAction(): Action
    {
        return Action::make('passTask')->label(__('partners.admin.review.pass'))->color('success')->size('sm')
            ->action(fn (array $arguments) => $this->decide($arguments, true, null));
    }

    public function failTaskAction(): Action
    {
        return Action::make('failTask')->label(__('partners.admin.review.needs_fix'))->color('warning')->size('sm')
            ->modalHeading(__('partners.admin.review.needs_fix'))
            ->schema([
                Textarea::make('note')->label(__('partners.admin.review.note'))->helperText(__('partners.admin.review.note_hint'))
                    ->rows(3)->required()->minLength(AnswerReviewItem::NOTE_MIN)->maxLength(AnswerReviewItem::NOTE_MAX),
            ])
            ->action(fn (array $data, array $arguments) => $this->decide($arguments, false, is_string($data['note'] ?? null) ? $data['note'] : ''));
    }

    protected function getHeaderActions(): array
    {
        $open = fn (): bool => $this->review()->status === ReviewStatus::Open && PartnerResource::may(ApprovePartner::PERMISSION);

        return [
            Action::make('approve')->label(__('partners.admin.review.approve'))->color('success')
                ->visible($open)
                ->requiresConfirmation()
                ->modalHeading(fn (): string => __('partners.admin.review.approve_heading', ['business' => $this->partner()->trading_name]))
                ->modalDescription(fn (): string => TwoPersonRule::needed($this->partner()) && $this->review()->first_approved_by === null
                    ? __('partners.admin.review.approve_first') : __('partners.admin.review.approve_effect'))
                ->modalSubmitActionLabel(__('partners.admin.review.approve'))
                ->action(function (): void {
                    try {
                        $review = app(ApprovePartner::class)->handle(PartnerResource::actor(), $this->review());
                    } catch (AuthorizationException) {
                        abort(403);
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->persistent()->send();

                        return;
                    }
                    if ($review->status !== ReviewStatus::Decided) {
                        Notification::make()->success()->title(__('partners.admin.review.first_approved'))->send();

                        return;
                    }
                    Notification::make()->success()->title(__('partners.admin.review.approved', ['business' => $this->partner()->trading_name]))->send();
                    $this->redirect(ReviewResource::getUrl('index'));
                }),
            Action::make('request_changes')->label(__('partners.admin.review.request_changes'))->color('warning')
                ->visible($open)
                ->modalHeading(fn (): string => __('partners.admin.review.request_heading', ['business' => $this->partner()->trading_name]))
                ->modalDescription(__('partners.admin.review.request_lead'))
                ->modalSubmitActionLabel(__('partners.admin.review.request_send'))
                ->schema(fn (): array => $this->requestSchema())
                ->action(function (array $data): void {
                    try {
                        app(RequestChanges::class)->handle(PartnerResource::actor(), $this->review(), self::changeItems($data),
                            is_string($data['message'] ?? null) ? $data['message'] : null);
                    } catch (AuthorizationException) {
                        abort(403);
                    } catch (ValidationException $e) {
                        throw PartnerResource::onForm($e, 'mountedActions.0.data.');
                    }
                    Notification::make()->success()->title(__('partners.admin.review.requested', ['business' => $this->partner()->trading_name]))->send();
                    $this->redirect(ReviewResource::getUrl('index'));
                }),
            Action::make('reject')->label(__('partners.admin.review.reject'))->color('danger')
                ->visible($open)
                ->modalHeading(fn (): string => __('partners.admin.review.reject_heading', ['business' => $this->partner()->trading_name]))
                ->modalSubmitActionLabel(__('partners.admin.review.reject'))
                ->schema([
                    Select::make('reason')->label(__('partners.admin.review.reason'))->native()->required()
                        ->options(collect(RejectReason::cases())->mapWithKeys(fn (RejectReason $r): array => [$r->value => $r->label()])->all()),
                    Textarea::make('message')->label(__('partners.admin.review.message'))->helperText(__('partners.admin.review.message_hint'))
                        ->rows(5)->required()->minLength(RejectPartner::MESSAGE_MIN)->maxLength(RejectPartner::MESSAGE_MAX),
                ])
                ->action(function (array $data): void {
                    $reason = RejectReason::tryFrom(is_string($data['reason'] ?? null) ? $data['reason'] : '');
                    abort_if($reason === null, 422);
                    try {
                        app(RejectPartner::class)->handle(PartnerResource::actor(), $this->review(), $reason, is_string($data['message'] ?? null) ? $data['message'] : '');
                    } catch (AuthorizationException) {
                        abort(403);
                    } catch (ValidationException $e) {
                        throw PartnerResource::onForm($e, 'mountedActions.0.data.');
                    }
                    Notification::make()->success()->title(__('partners.admin.review.rejected', ['business' => $this->partner()->trading_name]))->send();
                    $this->redirect(ReviewResource::getUrl('index'));
                }),
        ];
    }

    /**
     * The "Request changes" form: a box per task and per business field a task holds, each with a note shown once
     * it is ticked (a server round trip, CSP-safe), and an optional message.
     *
     * @return list<Component>
     */
    private function requestSchema(): array
    {
        $partner = $this->partner();
        $resolved = app(RequirementResolver::class)->for($partner);
        $item = fn (string $group, string $key, string $label): array => [
            Checkbox::make("{$group}.{$key}")->label($label)->live(),
            Textarea::make("{$group}_notes.{$key}")->label(__('partners.admin.review.request_note', ['item' => $label]))
                ->helperText(__('partners.admin.review.request_note_hint'))->rows(2)
                ->required()->minLength(RequestChanges::NOTE_MIN)->maxLength(RequestChanges::NOTE_MAX)
                ->visible(fn (Get $get): bool => $get("{$group}.{$key}") === true),
        ];

        $tasks = [];
        foreach (Checklist::for($partner)->tasks() as $task) {
            array_push($tasks, ...$item('tasks', $task->key, $task->label));
        }
        $fields = [];
        foreach (PartnerField::cases() as $field) {
            if (FieldOwners::in($resolved, $field) !== null) {
                array_push($fields, ...$item('fields', $field->value, (string) __('partners.task.fields.'.$field->value)));
            }
        }

        return [
            Fieldset::make(__('partners.admin.review.request_fields'))->schema($fields)->columns(1),
            Fieldset::make(__('partners.admin.review.request_tasks'))->schema($tasks)->columns(1),
            Textarea::make('message')->label(__('partners.admin.review.request_message'))->rows(3)->maxLength(RequestChanges::MESSAGE_MAX),
        ];
    }

    /**
     * The ticked boxes of the form as change items, with their notes.
     *
     * @param  array<string, mixed>  $data
     * @return list<ChangeItem>
     */
    private static function changeItems(array $data): array
    {
        $items = [];
        foreach (['tasks' => ChangeItem::TASK, 'fields' => ChangeItem::FIELD] as $group => $target) {
            $ticked = is_array($data[$group] ?? null) ? $data[$group] : [];
            $notes = is_array($data[$group.'_notes'] ?? null) ? $data[$group.'_notes'] : [];
            foreach ($ticked as $key => $on) {
                if ($on === true) {
                    $note = $notes[$key] ?? '';
                    $items[] = new ChangeItem($target, (string) $key, is_string($note) ? $note : '');
                }
            }
        }

        return $items;
    }

    protected function resolveRecord(int|string $key): Model
    {
        return PartnerReview::query()->withoutGlobalScopes()->with(['partner', 'reviewer'])->where('ulid', (string) $key)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function decide(array $arguments, bool $ok, ?string $note): void
    {
        $key = is_string($arguments['key'] ?? null) ? $arguments['key'] : '';
        $row = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $this->partner()->id)->where('requirement_key', $key)->first();
        abort_unless($row instanceof PartnerRequirement, 404);
        try {
            app(DecideTask::class)->handle(PartnerResource::actor(), $row, $ok, $note);
        } catch (AuthorizationException) {
            abort(403);
        } catch (LogicException) {
            abort(404);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['mountedActions.0.data.note' => collect($e->errors())->flatten()->all()]);
        }
        Notification::make()->success()->title(__($ok ? 'partners.admin.review.passed' : 'partners.admin.review.failed'))->send();
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(): array
    {
        $review = $this->review();
        $partner = $this->partner();
        $user = PartnerResource::actor();
        $seesChecks = $user->can(PartnerDocumentController::PERMISSION);
        $mayWork = $review->status === ReviewStatus::Open && ReviewAccess::mayWork($user, $review);
        $checklist = Checklist::for($partner);
        $rows = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->where('applies', true)->get()->keyBy('requirement_key');

        $tasks = [];
        $bankKey = null;
        foreach ($checklist->tasks() as $task) {
            $row = $rows->get($task->key);
            if ($task->type === RequirementType::BankAccount) {
                $bankKey = $task->key;
            }
            $tasks[] = [
                'key' => $task->key,
                'label' => $task->label,
                'status' => $task->status->label(),
                'done' => $task->done,
                'note' => $task->note,
                'document' => $seesChecks && $row instanceof PartnerRequirement && ($row->media_id !== null || PartnerDocumentController::bankLetterId($row) !== null)
                    ? PartnerDocumentController::url($row) : null,
                'decide' => $mayWork && $row instanceof PartnerRequirement && $row->status === RequirementStatus::Submitted,
            ];
        }

        $account = BankAccount::query()->where('owner_type', $partner->getMorphClass())->where('owner_id', $partner->id)
            ->whereIn('status', BankAccountStatus::CURRENT)->first();
        $bankRow = $bankKey === null ? null : $rows->get($bankKey);

        return [
            'review' => [
                'round' => $review->round,
                'status' => $partner->status->label(),
                'due' => ReviewResource::dueText($review->sla_due_at),
                'overdue' => $review->isOverdue(),
                'reviewer' => $review->reviewer->name ?? __('partners.admin.reviews.not_assigned'),
                'open' => $review->status === ReviewStatus::Open,
                'firstApproval' => $review->first_approved_by === null ? null
                    : (\Modules\Identity\Models\User::query()->whereKey($review->first_approved_by)->value('name') ?? '—'),
            ],
            'mayWork' => $mayWork,
            'details' => ViewPartner::details($partner),
            'flags' => array_map(fn (array $flag): array => [
                'label' => PartnerFlag::tryFrom($flag['flag'])?->label() ?? $flag['flag'],
                'at' => ViewPartner::lagos(CarbonImmutable::parse($flag['at'])),
                'detail' => self::detailWords($flag['detail']),
            ], $partner->flags),
            'seesChecks' => $seesChecks,
            'checks' => ViewPartner::checks($partner, $seesChecks),
            'tasks' => $tasks,
            'bank' => $account === null ? null : [
                'bank' => $account->bank_name,
                'last4' => $account->account_no_last4,
                'score' => $account->name_score === null ? '—' : (string) $account->name_score,
                'status' => (string) __('partners.admin.review.bank_status.'.$account->status->value),
                'letter' => $seesChecks && $account->media_id !== null && $bankRow instanceof PartnerRequirement ? PartnerDocumentController::url($bankRow) : null,
                'key' => $bankKey,
                'decide' => $mayWork && $account->status === BankAccountStatus::Review && $bankRow instanceof PartnerRequirement
                    && $bankRow->status === RequirementStatus::Submitted,
            ],
            'signatures' => ViewPartner::signatures($partner),
            'deals' => app(PartnerDeals::class)->firstDealsPreview($partner),
            'items' => array_map(fn (array $row): array => [
                'key' => $row['item']->key,
                'label' => $row['item']->label(),
                'help' => $row['item']->help(),
            ], $review->items()),
            'history' => $this->history($review, $partner),
            'activity' => $this->activity($partner),
        ];
    }

    /**
     * @return list<array{round: int, decision: string, reason: string|null, date: string, reviewer: string}>
     */
    private function history(PartnerReview $review, Partner $partner): array
    {
        return array_values(PartnerReview::query()->withoutGlobalScopes()->with('reviewer')
            ->where('partner_id', $partner->id)->where('id', '!=', $review->id)->where('status', ReviewStatus::Decided)
            ->orderByDesc('round')->get()
            ->map(fn (PartnerReview $r): array => [
                'round' => $r->round,
                'decision' => $r->decision?->label() ?? '',
                'reason' => $r->reason?->label(),
                'date' => $r->decided_at === null ? '' : ViewPartner::lagos($r->decided_at),
                'reviewer' => $r->reviewer->name ?? '—',
            ])->all());
    }

    /**
     * The partner's audit entries by action and date only, newest first.
     *
     * @return list<array{action: string, date: string}>
     */
    private function activity(Partner $partner): array
    {
        return array_values(AuditEntry::query()->where('subject_type', $partner->getMorphClass())->where('subject_id', (string) $partner->id)
            ->orderByDesc('id')->limit(30)->get(['action', 'created_at'])
            ->map(fn (AuditEntry $e): array => ['action' => $e->action, 'date' => ViewPartner::lagos($e->created_at)])->all());
    }

    /**
     * A flag's detail in words: "key: value" for numbers and status words; ulids are left out.
     *
     * @param  array<string, mixed>  $detail
     */
    private static function detailWords(array $detail): string
    {
        $words = [];
        foreach ($detail as $key => $value) {
            if (is_scalar($value) && ! (is_string($value) && preg_match('/^[0-9a-z]{26}$/', $value) === 1)) {
                $words[] = str_replace('_', ' ', $key).': '.(is_bool($value) ? ($value ? __('partners.agreements.yes') : __('partners.agreements.no')) : (string) $value);
            }
        }

        return implode(' · ', $words);
    }

    private function review(): PartnerReview
    {
        $record = $this->getRecord();
        if (! $record instanceof PartnerReview) {
            throw new LogicException('Expected a review round.');
        }

        return $record;
    }

    private function partner(): Partner
    {
        return $this->review()->partner ?? throw new LogicException('The round has no partner.');
    }
}
