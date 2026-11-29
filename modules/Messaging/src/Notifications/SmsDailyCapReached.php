<?php

declare(strict_types=1);

namespace Modules\Messaging\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent once a day, to staff who see system health, when text messages stop
 * because today's cap (messaging.sms.daily_cap) has been reached.
 */
final class SmsDailyCapReached extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $cap) {}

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
            ->subject(__('messaging.notifications.cap_reached.subject'))
            ->line(__('messaging.notifications.cap_reached.intro', ['cap' => $this->cap]))
            ->line(__('messaging.notifications.cap_reached.next'))
            ->action(__('messaging.notifications.cap_reached.action'), url('/admin/health'));
    }

    /**
     * @return array{cap: int}
     */
    public function toArray(object $notifiable): array
    {
        return ['cap' => $this->cap];
    }
}
