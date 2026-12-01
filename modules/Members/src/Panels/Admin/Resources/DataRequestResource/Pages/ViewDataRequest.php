<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Admin\Resources\DataRequestResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Modules\Members\Actions\DecideDataRequest;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Models\DataRequest;
use Modules\Members\Panels\Admin\Resources\DataRequestResource;

/**
 * One data request. Open corrections have Mark in progress, Complete and Refuse
 * (both with a reply note, texted to the member as "open the app"). Exports
 * and deletions have no actions.
 */
final class ViewDataRequest extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    protected static string $resource = DataRequestResource::class;

    public function getTitle(): string
    {
        return $this->request()->type->label();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('progress')
                ->label(__('members.data_requests.progress'))
                ->color('gray')
                ->visible(fn (): bool => $this->decidable() && $this->request()->status === DataRequestStatus::Received)
                ->action(fn () => $this->decide(DataRequestStatus::InProgress, null, 'members.data_requests.progress_done')),
            $this->answer('complete', DataRequestStatus::Completed, 'primary'),
            $this->answer('refuse', DataRequestStatus::Refused, 'danger'),
        ];
    }

    private function answer(string $name, DataRequestStatus $status, string $colour): Action
    {
        return Action::make($name)
            ->label(__('members.data_requests.'.$name))
            ->modalSubmitActionLabel(__('members.data_requests.'.$name))
            ->color($colour)
            ->visible(fn (): bool => $this->decidable())
            ->requiresConfirmation()
            ->modalHeading(__('members.data_requests.'.$name.'_heading'))
            ->schema([
                Textarea::make('note')->label(__('members.data_requests.note'))->helperText(__('members.data_requests.note_hint'))
                    ->required()->maxLength(1000)->rows(3),
            ])
            ->action(fn (array $data) => $this->decide($status, (string) ($data['note'] ?? ''), 'members.data_requests.'.$name.'_done'));
    }

    private function decide(DataRequestStatus $status, ?string $note, string $done): void
    {
        app(DecideDataRequest::class)->handle(DataRequestResource::actor(), $this->request(), $status, $note);

        Notification::make()->success()->title(__($done))->send();
        $this->redirect(DataRequestResource::getUrl('view', ['record' => $this->request()]));
    }

    private function decidable(): bool
    {
        $request = $this->request();

        return $request->type === DataRequestType::Correct && $request->status->isOpen();
    }

    private function request(): DataRequest
    {
        $record = $this->getRecord();
        abort_unless($record instanceof DataRequest, 404);

        return $record;
    }
}
