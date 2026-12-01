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

/**
 * To the person who uploaded a member list: it is ready to check, or we could
 * not read it (S3.04). Holds the list id only; no file name or cell values.
 */
final class MemberListProcessed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $listId, public readonly bool $ready) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = $this->ready ? 'ready' : 'failed';
        $mail = (new MailMessage)
            ->subject(__("members.mail.list_processed.{$key}_subject"))
            ->line(__("members.mail.list_processed.{$key}_intro"));

        $url = $this->url();

        return $url === null ? $mail : $mail->action(__('members.mail.list_processed.action'), $url);
    }

    /**
     * @return array{list: string|null, ready: bool}
     */
    public function toArray(object $notifiable): array
    {
        return ['list' => MemberList::query()->withoutGlobalScopes()->whereKey($this->listId)->value('ulid'), 'ready' => $this->ready];
    }

    private function url(): ?string
    {
        $list = MemberList::query()->withoutGlobalScopes()->find($this->listId);
        $organisation = $list?->organisation;
        if (! $organisation instanceof Organisation) {
            return null;
        }

        return MemberListResource::getUrl('index', panel: 'union', tenant: $organisation);
    }
}
