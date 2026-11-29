<?php

declare(strict_types=1);

namespace Modules\Orgs\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the person who sent a union application that was turned down, with the reviewer's note.
 */
final class UnionApplicationRejected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $union, public readonly string $note) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('orgs.mail.rejected.subject', ['union' => $this->union]))
            ->line(__('orgs.mail.rejected.intro', ['union' => $this->union]))
            ->line(__('orgs.mail.rejected.note', ['note' => $this->note]))
            ->line(__('orgs.mail.rejected.next'));
    }
}
