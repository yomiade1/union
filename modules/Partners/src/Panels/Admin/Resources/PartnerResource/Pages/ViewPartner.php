<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\PartnerResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use App\Support\Security\Mask;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Media\Media;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\InviteToFinish;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Actions\ResetCheckTask;
use Modules\Partners\Actions\RunCheck;
use Modules\Partners\Actions\WaiveRequirement;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Checks\CheckTasks;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Http\Controllers\Admin\AgreementPdfController;
use Modules\Partners\Http\Controllers\Admin\PartnerDocumentController;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\TaxNumber;

/**
 * One partner for staff (S4.24, PTR-13, PARTNERS §14): its details (the
 * contact email and phone in full only here), flags, the setup checklist
 * (status, note, due date, filled in by our team, early review), documents
 * (signed staff downloads), identity checks (details only for
 * partners.checks.view), agreement signatures with their PDF copies and the
 * team (emails masked). Actions: Edit details and Invite to finish (a partner
 * our team set up, still a draft, partners.partners.manage), Resend invite,
 * and Waive on a waivable task (partners.requirements.waive). The agreement
 * task is always the partner's own to do.
 */
final class ViewPartner extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.partner_view';

    protected static string $resource = PartnerResource::class;

    public function getTitle(): string
    {
        return $this->partner()->trading_name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('partners::panels.admin.partner-checklist')->viewData(fn (): array => $this->viewData()),
            $this->getRelationManagersContentComponent(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editDetails')->label(__('partners.admin.partners.edit_details_action'))->color('gray')
                ->visible(fn (): bool => EditPartnerDetails::mayEdit($this->partner()))
                ->url(fn (): string => PartnerResource::getUrl('details', ['record' => $this->partner()])),
            Action::make('inviteToFinish')->label(__('partners.admin.partners.invite'))
                ->visible(fn (): bool => $this->mayInvite() && InviteToFinish::invitedOwner($this->partner()) === null && ! $this->hasOwner())
                ->modalHeading(__('partners.admin.partners.invite'))
                ->modalDescription(__('partners.admin.partners.invite_hint'))
                ->modalSubmitActionLabel(__('partners.admin.partners.invite_send'))
                ->fillForm(fn (): array => ['name' => $this->partner()->contact_name, 'email' => $this->partner()->contact_email])
                ->schema([
                    TextInput::make('name')->label(__('partners.admin.partners.fields.owner'))->required()->maxLength(120),
                    TextInput::make('email')->label(__('partners.admin.partners.fields.email'))->email()->required()->maxLength(254),
                ])
                ->action(function (array $data): void {
                    try {
                        app(InviteToFinish::class)->handle(PartnerResource::actor(), $this->partner(),
                            is_string($data['name'] ?? null) ? $data['name'] : '', is_string($data['email'] ?? null) ? $data['email'] : '');
                    } catch (AuthorizationException|LogicException) {
                        abort(403);
                    } catch (ValidationException $e) {
                        throw PartnerResource::onForm($e, 'mountedActions.0.data.');
                    }
                    Notification::make()->success()->title(__('partners.admin.partners.invited'))->send();
                }),
            Action::make('resendInvite')->label(__('partners.admin.partners.resend'))->color('gray')
                ->visible(fn (): bool => $this->mayInvite() && InviteToFinish::invitedOwner($this->partner()) !== null)
                ->requiresConfirmation()
                ->modalDescription(__('partners.admin.partners.resend_hint'))
                ->modalSubmitActionLabel(__('partners.admin.partners.resend'))
                ->action(function (): void {
                    try {
                        app(InviteToFinish::class)->resend(PartnerResource::actor(), $this->partner());
                    } catch (AuthorizationException|LogicException) {
                        abort(403);
                    }
                    Notification::make()->success()->title(__('partners.admin.partners.invited'))->send();
                }),
        ];
    }

    public function waiveAction(): Action
    {
        return Action::make('waive')->label(__('partners.waive.button'))->color('gray')
            ->modalHeading(fn (array $arguments): string => __('partners.waive.title', ['task' => $this->taskLabel($arguments)]))
            ->modalDescription(__('partners.waive.hint'))
            ->modalSubmitActionLabel(__('partners.waive.button'))
            ->schema([
                Textarea::make('note')->label(__('partners.waive.note'))->rows(3)->required()
                    ->minLength(WaiveRequirement::NOTE_MIN)->maxLength(WaiveRequirement::NOTE_MAX),
            ])
            ->action(function (array $data, array $arguments): void {
                $key = is_string($arguments['key'] ?? null) ? $arguments['key'] : '';
                $row = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
                    ->where('partner_id', $this->partner()->id)->where('requirement_key', $key)->first();
                abort_unless($row instanceof PartnerRequirement, 404);
                try {
                    app(WaiveRequirement::class)->handle(PartnerResource::actor(), $row, is_string($data['note'] ?? null) ? $data['note'] : '');
                } catch (AuthorizationException) {
                    abort(403);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['mountedActions.0.data.note' => collect($e->errors())->flatten()->all()]);
                }
                Notification::make()->success()->title(__('partners.waive.done'))->send();
            });
    }

    /**
     * Lets the partner check a NIN again (M4 close review: one answered check per task).
     */
    public function resetCheckAction(): Action
    {
        return Action::make('resetCheck')->label(__('partners.waive.reset'))->color('gray')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => __('partners.waive.reset_title', ['task' => $this->taskLabel($arguments)]))
            ->modalDescription(__('partners.waive.reset_hint'))
            ->modalSubmitActionLabel(__('partners.waive.reset'))
            ->action(function (array $arguments): void {
                $key = is_string($arguments['key'] ?? null) ? $arguments['key'] : '';
                $row = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
                    ->where('partner_id', $this->partner()->id)->where('requirement_key', $key)->first();
                abort_unless($row instanceof PartnerRequirement, 404);
                try {
                    app(ResetCheckTask::class)->handle(PartnerResource::actor(), $row);
                } catch (AuthorizationException) {
                    abort(403);
                } catch (InvalidArgumentException) {
                    abort(404);
                }
                Notification::make()->success()->title(__('partners.waive.reset_done'))->send();
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(): array
    {
        $partner = $this->partner();
        $user = PartnerResource::actor();
        $seesChecks = $user->can(PartnerDocumentController::PERMISSION);
        $mayWaive = $user->can(WaiveRequirement::PERMISSION);
        $mayReset = $user->can(RunCheck::STAFF_PERMISSION);
        $checklist = Checklist::for($partner);
        $rows = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->where('applies', true)->get()->keyBy('requirement_key');

        $tasks = [];
        foreach ($checklist->tasks() as $task) {
            $row = $rows->get($task->key);
            $tasks[] = [
                'key' => $task->key,
                'label' => $task->label,
                'status' => $task->status->label(),
                'done' => $task->done,
                'note' => $task->note,
                'due' => $task->dueAt === null ? null : self::lagos($task->dueAt),
                'byStaff' => $task->byStaff && $task->status !== RequirementStatus::Waived,
                'earlyReview' => $task->earlyReviewAt === null ? null : self::lagos($task->earlyReviewAt),
                'partnersOwn' => $task->type === RequirementType::Agreement,
                'waive' => $mayWaive && $row instanceof PartnerRequirement && $task->type !== RequirementType::Agreement
                    && WaiveRequirement::waivable($partner, $row),
                'reset' => $mayReset && $row instanceof PartnerRequirement && CheckTasks::ninAnswered($row),
            ];
        }

        $documents = [];
        foreach ($rows->filter(fn (PartnerRequirement $row): bool => $row->media_id !== null) as $row) {
            $documents[] = [
                'label' => $checklist->find($row->requirement_key)->label ?? $row->requirement_key,
                'expires' => $row->expires_at === null ? null : self::lagos($row->expires_at),
                'url' => $seesChecks ? PartnerDocumentController::url($row) : null,
            ];
        }

        return [
            'details' => self::details($partner),
            'flags' => array_map(fn (array $flag): array => [
                'label' => PartnerFlag::tryFrom($flag['flag'])?->label() ?? $flag['flag'],
                'at' => self::lagos(CarbonImmutable::parse($flag['at'])),
            ], $partner->flags),
            'tasks' => $tasks,
            'documents' => $documents,
            'seesChecks' => $seesChecks,
            'checks' => self::checks($partner, $seesChecks),
            'signatures' => self::signatures($partner),
            'team' => $this->team($partner),
        ];
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public static function details(Partner $partner): array
    {
        $partner->loadMissing(['type', 'category']);
        $rows = [
            'legal_name' => $partner->legal_name,
            'business_name' => $partner->trading_name,
            'type' => $partner->type?->label(),
            'category' => $partner->category?->label(),
            'tier' => $partner->tier->label(),
            'state' => NigerianStates::name($partner->state),
            'cac_no' => $partner->cac_no,
            'tin' => $partner->tin === null ? null : TaxNumber::mask($partner->tin),
            'website' => $partner->website,
            'owner_name' => $partner->owner_name,
            'contact_name' => $partner->contact_name,
            'email' => $partner->contact_email,
            'phone' => phone_display($partner->contact_phone_e164).($partner->contact_phone_confirmed_at === null ? ' '.__('partners.admin.partners.not_confirmed') : ''),
            'status' => $partner->status->label(),
            'assisted' => $partner->assisted ? __('partners.agreements.yes') : __('partners.agreements.no'),
            'handed_over' => $partner->handed_over_at === null ? null : self::lagos($partner->handed_over_at),
        ];

        $out = [];
        foreach ($rows as $key => $value) {
            $out[] = ['label' => (string) __('partners.admin.partners.fields.'.$key), 'value' => is_string($value) && $value !== '' ? $value : '—'];
        }

        return $out;
    }

    /**
     * @return list<array{type: string, status: string, score: string, date: string, details: list<string>}>
     */
    public static function checks(Partner $partner, bool $seesDetails): array
    {
        return array_values(PartnerCheck::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->orderByDesc('id')->limit(20)->get()
            ->map(fn (PartnerCheck $check): array => [
                'type' => $check->type->label(),
                'status' => (string) __('partners.admin.partners.check_status.'.$check->status->value),
                'score' => $check->name_score === null ? '—' : (string) $check->name_score,
                'date' => $check->created_at === null ? '' : self::lagos(CarbonImmutable::instance($check->created_at)),
                'details' => $seesDetails ? self::flatten($check->result ?? []) : [],
            ])->all());
    }

    /**
     * @return list<array{version: string, name: string, date: string, url: string|null}>
     */
    public static function signatures(Partner $partner): array
    {
        $acceptances = AgreementAcceptance::query()->where('acceptor_type', $partner->getMorphClass())->where('acceptor_id', $partner->id)
            ->orderByDesc('id')->get();
        $versions = Agreement::query()->whereIn('id', $acceptances->pluck('agreement_id'))->pluck('version', 'id');
        $copies = Media::query()->whereIn('id', $acceptances->pluck('pdf_media_id')->filter())->pluck('id')->all();

        return array_values($acceptances->map(fn (AgreementAcceptance $a): array => [
            'version' => (string) ($versions[$a->agreement_id] ?? ''),
            'name' => $a->signed_name,
            'date' => $a->created_at === null ? '' : self::lagos($a->created_at),
            'url' => in_array($a->pdf_media_id, $copies, true) ? AgreementPdfController::url($a) : null,
        ])->all());
    }

    /**
     * @return list<array{name: string, role: string, email: string, status: string}>
     */
    private function team(Partner $partner): array
    {
        return array_values(User::query()
            ->join('partner_user', 'partner_user.user_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'partner_user.role_id')
            ->where('partner_user.partner_id', $partner->id)
            ->where('partner_user.status', PartnerUserStatus::Active->value)
            ->orderBy('users.name')
            ->get(['users.name', 'users.email', 'users.status', 'roles.name as role_name'])
            ->map(fn (User $u): array => [
                'name' => (string) $u->name,
                'role' => (string) $u->getAttribute('role_name'),
                'email' => Mask::email((string) $u->email),
                'status' => (string) __('partners.admin.partners.user_status.'.$u->status->value),
            ])->all());
    }

    /**
     * A check's stored answer as "key: value" lines (lists of names joined).
     *
     * @param  array<array-key, mixed>  $result
     * @return list<string>
     */
    private static function flatten(array $result): array
    {
        $lines = [];
        foreach ($result as $key => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_map(fn (mixed $item): string => is_array($item) ? (string) ($item['name'] ?? '') : (string) (is_scalar($item) ? $item : ''), $value));
            }
            $lines[] = str_replace('_', ' ', (string) $key).': '.(is_scalar($value) ? (is_bool($value) ? (string) __($value ? 'partners.agreements.yes' : 'partners.agreements.no') : (string) $value) : '');
        }

        return $lines;
    }

    private function mayInvite(): bool
    {
        return PartnerResource::may(PartnerPolicy::MANAGE) && InviteToFinish::open($this->partner());
    }

    private function hasOwner(): bool
    {
        return PartnerUser::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $this->partner()->id)->where('status', PartnerUserStatus::Active->value)->exists();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function taskLabel(array $arguments): string
    {
        $key = is_string($arguments['key'] ?? null) ? $arguments['key'] : '';

        return Checklist::for($this->partner())->find($key)->label ?? $key;
    }

    public static function lagos(DateTimeInterface $at): string
    {
        return CarbonImmutable::instance($at)->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j M Y, g:ia');
    }

    private function partner(): Partner
    {
        $record = $this->getRecord();
        if (! $record instanceof Partner) {
            throw new LogicException('Expected a partner.');
        }

        return $record;
    }
}
