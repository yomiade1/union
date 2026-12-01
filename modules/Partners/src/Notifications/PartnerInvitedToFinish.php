<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Invite to finish" (S4.24, partners.invited_to_finish, PARTNERS §14): mail,
 * queued on `messages`, to the owner staff invited for a partner they set
 * up. With $url (a signed link to set a password, identity.invitation
 * valid_hours) the owner sets a password first; without it they already have
 * a partner account and sign in at $signInUrl.
 */
final class PartnerInvitedToFinish extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $partnerName,
        public readonly string $signInUrl,
        public readonly ?string $url = null,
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
        $mail = (new MailMessage)
            ->subject(__('partners.mail.invited_to_finish.subject', ['business' => $this->partnerName]))
            ->line(__('partners.mail.invited_to_finish.intro'));

        if ($this->url === null) {
            return $mail->action(__('partners.mail.invited.sign_in'), $this->signInUrl);
        }

        $hours = (int) setting('identity.invitation.valid_hours');

        return $mail->action(__('partners.mail.invited.action'), $this->url)
            ->line(trans_choice('identity.mail.invited.expiry', $hours, ['hours' => $hours]))
            ->line(__('partners.mail.invited.then', ['url' => $this->signInUrl]));
    }
}
