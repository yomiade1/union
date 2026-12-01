<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources\MemberListResource\Pages;

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use LogicException;
use Modules\Members\Actions\ActivateMemberList;
use Modules\Members\Actions\DiscardMemberList;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Models\MemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource;

/**
 * The report for one list (UNI-03): counts, up to 50 problem rows (row numbers
 * and problem names, never cell values), why a list failed, how many people on
 * a list in use have joined. A ready list can be used or discarded, a failed one
 * discarded; both ask first. The record is found inside the tenant's tree
 * (OrgScope), and members.lists.manage at the tenant covers every list below it.
 */
final class ViewMemberList extends ViewRecord
{
    use KeepsRecordOutOfSnapshot;

    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'members.union.lists.report';

    protected static string $resource = MemberListResource::class;

    public function getTitle(): string
    {
        return $this->memberList()->file_name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('activate')
                ->label(__('members.lists.activate'))
                ->modalSubmitActionLabel(__('members.lists.activate'))
                ->color('primary')
                ->visible(fn (): bool => $this->memberList()->status === MemberListStatus::Ready)
                ->requiresConfirmation()
                ->modalHeading(__('members.lists.activate_heading'))
                ->modalDescription(fn (): string => $this->activateBody())
                ->action(function (): void {
                    $this->run(fn () => app(ActivateMemberList::class)->handle(MemberListResource::actor(), $this->memberList()), 'members.lists.activated');
                }),
            Action::make('discard')
                ->label(__('members.lists.discard'))
                ->modalSubmitActionLabel(__('members.lists.discard'))
                ->color('danger')
                ->visible(fn (): bool => in_array($this->memberList()->status, DiscardMemberList::FROM, true))
                ->requiresConfirmation()
                ->modalHeading(__('members.lists.discard_heading'))
                ->modalDescription(__('members.lists.discard_body'))
                ->action(function (): void {
                    $this->run(fn () => app(DiscardMemberList::class)->handle(MemberListResource::actor(), $this->memberList()), 'members.lists.discarded');
                }),
        ];
    }

    private function run(callable $change, string $done): void
    {
        try {
            $change();
        } catch (LogicException) {
            Notification::make()->danger()->title(__('members.lists.changed'))->send();
            $this->redirect(MemberListResource::getUrl('view', ['record' => $this->memberList()]));

            return;
        }

        Notification::make()->success()->title(__($done))->send();
        $this->redirect(MemberListResource::getUrl('view', ['record' => $this->memberList()]));
    }

    private function activateBody(): string
    {
        $list = $this->memberList();
        $org = $list->organisation->name ?? '';
        $current = MemberList::query()->where('organisation_id', $list->organisation_id)
            ->where('status', MemberListStatus::Active)->first(['id', 'created_at']);

        return $current?->created_at === null
            ? __('members.lists.activate_body', ['org' => $org])
            : __('members.lists.activate_body_replaces', ['org' => $org, 'date' => $current->created_at->format('j M Y')]);
    }

    private function memberList(): MemberList
    {
        $record = $this->getRecord();
        abort_unless($record instanceof MemberList, 404);

        return $record;
    }
}
