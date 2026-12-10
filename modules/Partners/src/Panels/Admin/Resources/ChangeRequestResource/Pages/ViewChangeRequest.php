<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Admin\Resources\ChangeRequestResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\DecideChangeRequest;
use Modules\Partners\Enums\ChangeRequestStatus;
use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Panels\Admin\Resources\ChangeRequestResource;
use Modules\Partners\Panels\Admin\Resources\PartnerResource;

/**
 * One change request (S5.07): each field now and asked for (the tax number
 * masked on both sides), or the new location; Approve and Decline (with a
 * note for the business) while it is pending. Only the ulid is in the
 * Livewire snapshot.
 */
final class ViewChangeRequest extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.admin.change_view';

    protected static string $resource = ChangeRequestResource::class;

    public function getTitle(): string
    {
        return $this->request()->partner->trading_name ?? __('partners.admin.changes.one');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('partners::panels.admin.change-request')->viewData(fn (): array => $this->viewData()),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $pending = fn (): bool => $this->request()->status === ChangeRequestStatus::Pending && PartnerResource::may(DecideChangeRequest::PERMISSION);
        $business = fn (): string => $this->request()->partner->trading_name ?? '';

        return [
            Action::make('approve')->label(__('partners.admin.changes.approve'))->color('success')
                ->visible($pending)
                ->requiresConfirmation()
                ->modalHeading(fn (): string => __('partners.admin.changes.approve_heading', ['business' => $business()]))
                ->modalDescription(__('partners.admin.changes.approve_effect'))
                ->modalSubmitActionLabel(__('partners.admin.changes.approve'))
                ->action(fn () => $this->decide(true, null)),
            Action::make('decline')->label(__('partners.admin.changes.decline'))->color('danger')
                ->visible($pending)
                ->modalHeading(fn (): string => __('partners.admin.changes.decline_heading', ['business' => $business()]))
                ->modalSubmitActionLabel(__('partners.admin.changes.decline'))
                ->schema([
                    Textarea::make('note')->label(__('partners.admin.changes.note'))->helperText(__('partners.admin.changes.note_hint'))
                        ->rows(4)->required()->minLength(DecideChangeRequest::NOTE_MIN)->maxLength(DecideChangeRequest::NOTE_MAX),
                ])
                ->action(fn (array $data) => $this->decide(false, is_string($data['note'] ?? null) ? $data['note'] : '')),
        ];
    }

    protected function resolveRecord(int|string $key): Model
    {
        return ChangeRequest::query()->withoutGlobalScopes()->with(['partner', 'requester', 'reviewer'])->where('ulid', (string) $key)->firstOrFail();
    }

    private function decide(bool $approve, ?string $note): void
    {
        try {
            app(DecideChangeRequest::class)->handle(PartnerResource::actor(), $this->request(), $approve, $note);
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            if (array_key_exists('request', $e->errors())) {
                Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();

                return;
            }
            throw PartnerResource::onForm($e, 'mountedActions.0.data.');
        }
        Notification::make()->success()->title(__('partners.admin.changes.'.($approve ? 'approved' : 'declined')))->send();
        $this->redirect(ChangeRequestResource::getUrl('index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(): array
    {
        $request = $this->request();
        $location = $request->location();
        $rows = [];
        if ($location === null) {
            foreach ($request->fields as $name => $item) {
                $rows[] = [
                    'label' => __('partners.changes.fields.'.$name),
                    'before' => ChangeRequestResource::shown($name, $item['before']),
                    'after' => ChangeRequestResource::shown($name, $item['after']),
                ];
            }
        }

        return [
            'rows' => $rows,
            'location' => $location === null ? null : [
                'name' => $location->name,
                'address' => $location->address,
                'state' => NigerianStates::name($location->state),
                'lga' => $location->lga,
            ],
            'status' => $request->status->label(),
            'colour' => ChangeRequestResource::colour($request->status),
            'askedBy' => $request->requester->name ?? '',
            'askedOn' => PartnerResource::date($request->created_at),
            'decided' => $request->decided_at === null || $request->status === ChangeRequestStatus::Pending ? null : __('partners.admin.changes.decided_by', [
                'status' => $request->status->label(),
                'name' => $request->reviewer->name ?? '',
                'date' => PartnerResource::date($request->decided_at),
            ]),
            'note' => $request->note,
        ];
    }

    private function request(): ChangeRequest
    {
        $record = $this->getRecord();
        if (! $record instanceof ChangeRequest) {
            throw new LogicException('Expected a change request.');
        }

        return $record;
    }
}
