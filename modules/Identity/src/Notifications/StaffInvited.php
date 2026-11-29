<?php

declare(strict_types=1);

namespace Modules\Identity\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The invitation email with the signed link to set a password.
 */
final class StaffInvited extends Notification
{
    public function __construct(public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hours = (int) setting('identity.invitation.valid_hours');

        return (new MailMessage)
            ->subject(__('identity.mail.invited.subject', ['brand' => brand('name')]))
            ->line(__('identity.mail.invited.intro', ['brand' => brand('name')]))
            ->action(__('identity.mail.invited.action'), $this->url)
            ->line(trans_choice('identity.mail.invited.expiry', $hours, ['hours' => $hours]));
    }
}
