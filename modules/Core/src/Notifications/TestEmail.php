<?php

declare(strict_types=1);

namespace Modules\Core\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent by the installer to check that mail reaches the owner.
 */
final class TestEmail extends Notification
{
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
            ->subject(__('core.mail.test.subject'))
            ->line(__('core.mail.test.intro'))
            ->line(__('core.mail.test.next'));
    }
}
