<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To someone added to a partner's team (S4.07, S4.24). With $url (a signed
 * invitation link) they set a password first; without it they already have a
 * partner account and sign in at $signInUrl.
 */
final class PartnerUserInvited extends Notification implements ShouldQueue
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
            ->subject(__('partners.mail.invited.subject', ['partner' => $this->partnerName]))
            ->line(__('partners.mail.invited.intro', ['partner' => $this->partnerName]));

        if ($this->url === null) {
            return $mail->action(__('partners.mail.invited.sign_in'), $this->signInUrl);
        }

        $hours = (int) setting('identity.invitation.valid_hours');

        return $mail->action(__('partners.mail.invited.action'), $this->url)
            ->line(trans_choice('identity.mail.invited.expiry', $hours, ['hours' => $hours]))
            ->line(__('partners.mail.invited.then', ['url' => $this->signInUrl]));
    }
}
