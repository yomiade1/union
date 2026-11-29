<?php

declare(strict_types=1);

namespace Modules\Orgs\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To staff who review union applications: a new one is waiting. Holds the
 * union's name and the link only, no contact details.
 */
final class UnionApplicationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $application, public readonly string $union, public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('orgs.mail.received.subject', ['union' => $this->union]))
            ->line(__('orgs.mail.received.intro', ['union' => $this->union]))
            ->action(__('orgs.mail.received.action'), $this->url);
    }

    /**
     * @return array{application: string, union: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['application' => $this->application, 'union' => $this->union];
    }
}
