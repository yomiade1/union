<?php

declare(strict_types=1);

namespace Modules\Orgs\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To a new union admin. With $url (a signed invitation link) they set a password
 * first; without it they already have an account and sign in at $signInUrl.
 */
final class OrgAdminInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $organisation,
        public readonly string $signInUrl,
        public readonly ?string $url = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('orgs.mail.invited.subject', ['organisation' => $this->organisation]))
            ->line(__('orgs.mail.invited.intro', ['organisation' => $this->organisation]));

        if ($this->url === null) {
            return $mail->action(__('orgs.mail.invited.sign_in'), $this->signInUrl);
        }

        $hours = (int) setting('identity.invitation.valid_hours');

        return $mail->action(__('orgs.mail.invited.action'), $this->url)
            ->line(trans_choice('identity.mail.invited.expiry', $hours, ['hours' => $hours]));
    }
}
