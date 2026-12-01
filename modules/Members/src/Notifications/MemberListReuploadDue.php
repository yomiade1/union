<?php

declare(strict_types=1);

namespace Modules\Members\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Members\Models\MemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;

/**
 * To people who manage member lists: time to upload a fresh list (S3.05). Holds
 * the list id only.
 */
final class MemberListReuploadDue extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $listId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $list = $this->list();
        $organisation = $list?->organisation;

        $mail = (new MailMessage)
            ->subject(__('members.mail.list_reupload.subject'))
            ->line(__('members.mail.list_reupload.intro', [
                'org' => $organisation instanceof Organisation ? $organisation->name : '',
                'date' => $list?->effective_at?->format('j M Y') ?? '',
            ]));

        return $organisation instanceof Organisation
            ? $mail->action(__('members.mail.list_reupload.action'), MemberListResource::getUrl('upload', panel: 'union', tenant: $organisation))
            : $mail;
    }

    /**
     * @return array{list: string|null}
     */
    public function toArray(object $notifiable): array
    {
        return ['list' => $this->list()?->ulid];
    }

    private function list(): ?MemberList
    {
        return MemberList::query()->withoutGlobalScope(OrgScope::class)->find($this->listId);
    }
}
