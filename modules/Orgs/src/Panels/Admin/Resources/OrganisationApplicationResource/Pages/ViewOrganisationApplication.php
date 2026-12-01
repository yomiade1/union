<?php

declare(strict_types=1);

namespace Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;
use Modules\Orgs\Actions\ApproveUnionApplication;
use Modules\Orgs\Actions\RejectUnionApplication;
use Modules\Orgs\Enums\ApplicationStatus;
use Modules\Orgs\Models\OrganisationApplication;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource;

/**
 * One union application with Approve (makes the union and invites the contact)
 * and Reject (note required, emailed to the contact). Both ask first.
 */
final class ViewOrganisationApplication extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    protected static string $resource = OrganisationApplicationResource::class;

    public function getTitle(): string
    {
        return $this->application()->details['name'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label(__('orgs.applications.approve'))
                ->modalSubmitActionLabel(__('orgs.applications.approve'))
                ->color('primary')
                ->visible(fn (): bool => $this->application()->status === ApplicationStatus::Submitted)
                ->requiresConfirmation()
                ->modalHeading(fn (): string => __('orgs.applications.approve_heading', ['union' => $this->application()->details['name']]))
                ->modalDescription(fn (): string => __('orgs.applications.approve_effect', ['contact' => $this->application()->contact_name]))
                ->action(function (Action $action): void {
                    try {
                        $union = app(ApproveUnionApplication::class)->handle(OrganisationApplicationResource::actor(), $this->application());
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title(collect($e->errors())->flatten()->first() ?? $e->getMessage())->send();
                        $action->halt();

                        return;
                    }

                    Notification::make()->success()->title(__('orgs.applications.approved', ['union' => $union->name]))->send();
                    $this->redirect(OrganisationApplicationResource::getUrl('view', ['record' => $this->application()]));
                }),
            Action::make('reject')
                ->label(__('orgs.applications.reject'))
                ->modalSubmitActionLabel(__('orgs.applications.reject'))
                ->color('danger')
                ->visible(fn (): bool => $this->application()->status === ApplicationStatus::Submitted)
                ->requiresConfirmation()
                ->modalHeading(fn (): string => __('orgs.applications.reject_heading', ['union' => $this->application()->details['name']]))
                ->modalDescription(__('orgs.applications.reject_effect'))
                ->schema([
                    Textarea::make('note')->label(__('orgs.applications.note'))->helperText(__('orgs.applications.note_hint'))
                        ->required()->maxLength(1000)->rows(3),
                ])
                ->action(function (array $data): void {
                    app(RejectUnionApplication::class)->handle(OrganisationApplicationResource::actor(), $this->application(), (string) ($data['note'] ?? ''));

                    Notification::make()->success()->title(__('orgs.applications.rejected', ['union' => $this->application()->details['name']]))->send();
                    $this->redirect(OrganisationApplicationResource::getUrl('view', ['record' => $this->application()]));
                }),
        ];
    }

    private function application(): OrganisationApplication
    {
        $record = $this->getRecord();
        abort_unless($record instanceof OrganisationApplication, 404);

        return $record;
    }
}
