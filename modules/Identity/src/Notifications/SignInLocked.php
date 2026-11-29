<?php

declare(strict_types=1);

namespace Modules\Identity\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a user their account was locked after repeated failed sign-ins.
 */
final class SignInLocked extends Notification
{
    public function __construct(public readonly int $minutes) {}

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
            ->subject(__('identity.mail.locked.subject', ['brand' => brand('name')]))
            ->line(trans_choice('identity.mail.locked.intro', $this->minutes, ['minutes' => $this->minutes]))
            ->line(__('identity.mail.locked.not_you'));
    }
}
