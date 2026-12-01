<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources\ApprovalResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\URL;
use LogicException;
use Modules\Core\Media\Media;
use Modules\Members\Actions\ApproveMember;
use Modules\Members\Actions\RejectMember;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Http\Controllers\Union\PayslipController;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Panels\Union\Resources\ApprovalResource;
use Modules\Members\Support\ReasonLabels;
use Modules\Orgs\Models\Organisation;

/**
 * One open item (UNI-02): who sent it, why it needs a person, the full staff
 * number they typed next to the list row, or the payslip photo behind a
 * 5-minute signed URL; approve (or approve as retired) or reject with a note.
 * The record is found inside the tenant's tree (OrgScope), and the decision needs
 * members.approvals.manage at the record's own organisation. The one place with
 * the full number and the photo.
 */
final class ReviewApproval extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'members.union.approvals.review';

    protected static string $resource = ApprovalResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $organisation = $this->verification()->organisation;
        abort_unless($organisation instanceof Organisation && ApprovalResource::mayDecide($organisation), 404);
    }

    public function getTitle(): string
    {
        return (string) ($this->member()->user->name ?? __('members.approvals.one'));
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('members::panels.union.review-approval')->viewData(fn (): array => $this->viewData()),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')->label(__('members.approvals.approve'))->color('primary')
                ->modalHeading(__('members.approvals.approve_one'))
                ->modalSubmitActionLabel(__('members.approvals.approve'))
                ->modalCancelActionLabel(__('members.approvals.keep_waiting'))
                ->schema([ApprovalResource::noteField()])
                ->action(fn (array $data) => $this->decide(fn () => app(ApproveMember::class)->handle(ApprovalResource::actor(), $this->verification(), ApprovalResource::note($data['note'] ?? null)), 'members.approvals.approved')),
            Action::make('approve_retired')->label(__('members.approvals.approve_retired'))->color('gray')
                ->visible(fn (): bool => $this->verification()->reason === MatchReason::RetiredOnList->value
                    || Member::retiredAccess($this->verification()->organisation))
                ->modalHeading(__('members.approvals.approve_retired'))
                ->modalSubmitActionLabel(__('members.approvals.approve_retired'))
                ->modalCancelActionLabel(__('members.approvals.keep_waiting'))
                ->schema([ApprovalResource::noteField()])
                ->action(fn (array $data) => $this->decide(fn () => app(ApproveMember::class)->handle(ApprovalResource::actor(), $this->verification(), ApprovalResource::note($data['note'] ?? null), asRetired: true), 'members.approvals.approved')),
            Action::make('reject')->label(__('members.approvals.reject'))->color('danger')
                ->modalHeading(trans_choice('members.approvals.reject_heading', 1, ['count' => 1]))
                ->modalDescription(__('members.approvals.reject_body'))
                ->modalSubmitActionLabel(trans_choice('members.approvals.reject_button', 1, ['count' => 1]))
                ->modalCancelActionLabel(__('members.approvals.keep_waiting'))
                ->schema(ApprovalResource::rejectFields())
                ->action(fn (array $data) => $this->decide(fn () => app(RejectMember::class)->handle(ApprovalResource::actor(), $this->verification(), RejectReason::from((string) $data['reason']), ApprovalResource::note($data['note'] ?? null)), 'members.approvals.rejected')),
        ];
    }

    private function decide(callable $change, string $done): void
    {
        try {
            $change();
            Notification::make()->success()->title(trans_choice($done, 1, ['count' => 1]))->send();
        } catch (LogicException|AuthorizationException) {
            Notification::make()->warning()->title(__('members.approvals.decided_already'))->send();
        } catch (ProofRefused) {
            Notification::make()->warning()->title(__('members.approvals.number_in_use'))->send();
        }

        $this->redirect(ListApprovals::getUrl());
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(): array
    {
        $verification = $this->verification();
        $member = $this->member();
        $row = $verification->row;
        $raw = $row === null ? [] : $row->raw;
        $cell = fn (string $key): string => is_string($raw[$key] ?? null) && trim($raw[$key]) !== '' ? trim($raw[$key]) : '—';
        $firstName = $member->meta['first_name'] ?? null;

        $compare = $row === null ? [] : [
            [__('members.approvals.columns.staff_no'), (string) ($member->staff_no ?? '—'),
                $member->staff_no_hash !== null && $member->staff_no_hash === $row->staff_no_hash ? __('members.approvals.same') : $cell('staff_no')],
            [__('members.approvals.surname'), (string) ($member->surname ?? '—'), $cell('surname')],
            [__('members.approvals.first_name'), is_string($firstName) && $firstName !== '' ? $firstName : '—', $cell('first_name')],
            [__('members.approvals.columns.branch'), (string) ($verification->organisation->name ?? '—'), $cell('branch')],
            [__('members.approvals.retired'), '—', $row->retired ? __('members.approvals.yes') : __('members.approvals.no')],
        ];

        return [
            'name' => (string) ($member->user->name ?? '—'),
            'branch' => (string) ($verification->organisation->name ?? '—'),
            'method' => ApprovalResource::methodLabel($verification->method),
            'sent' => $verification->created_at?->format('j M Y, g:ia') ?? '—',
            'reason' => ReasonLabels::label($verification->reason, $row),
            'colour' => ReasonLabels::colour($verification->reason),
            'staffNo' => $member->staff_no,
            'compare' => $compare,
            'photo' => $this->photoUrl(),
        ];
    }

    private function photoUrl(): ?string
    {
        $verification = $this->verification();
        $media = $verification->evidence;
        $tenant = Filament::getTenant();
        if (! $media instanceof Media || ! $tenant instanceof Organisation || ($media->expires_at !== null && $media->expires_at->isPast())) {
            return null;
        }

        return URL::temporarySignedRoute('filament.union.members.payslips.show', now()->addMinutes(PayslipController::URL_MINUTES), [
            'tenant' => $tenant->ulid,
            'verification' => $verification->ulid,
        ]);
    }

    private function verification(): MemberVerification
    {
        $record = $this->getRecord();
        abort_unless($record instanceof MemberVerification, 404);

        return $record;
    }

    private function member(): Member
    {
        $member = $this->verification()->member;
        abort_unless($member instanceof Member, 404);

        return $member;
    }
}
