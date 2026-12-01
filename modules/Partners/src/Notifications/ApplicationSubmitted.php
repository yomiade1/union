<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the partner's contact email: the application was sent for review (S4.10).
 * Holds the trading name and the promised working days only.
 */
final class ApplicationSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $name,
        public readonly int $days,
    ) {
        $this->onQueue('messages');
    }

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
            ->subject(__('partners.mail.submitted.subject', ['partner' => $this->name]))
            ->line(trans_choice('partners.review.submitted', $this->days, ['days' => $this->days]));
    }
}
