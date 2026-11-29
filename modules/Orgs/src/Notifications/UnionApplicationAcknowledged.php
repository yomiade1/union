<?php

declare(strict_types=1);

namespace Modules\Orgs\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the person who sent a union application (on demand: they have no account yet).
 */
final class UnionApplicationAcknowledged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $union, public readonly int $days) {}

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
            ->subject(__('orgs.mail.acknowledged.subject'))
            ->line(__('orgs.mail.acknowledged.intro', ['union' => $this->union]))
            ->line(__('orgs.mail.acknowledged.next', ['days' => $this->days]));
    }
}
