<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To someone who asked to join a partner's team: the owner said no (S4.07).
 * Sent to the address they gave (they have no account), with the owner's
 * note when there is one.
 */
final class PartnerAccessDeclined extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $partnerName,
        public readonly ?string $note = null,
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
            ->subject(__('partners.mail.access_declined.subject', ['partner' => $this->partnerName]))
            ->line(__('partners.mail.access_declined.intro', ['partner' => $this->partnerName]));

        if ($this->note !== null && $this->note !== '') {
            $mail->line(__('partners.mail.access_declined.note', ['note' => $this->note]));
        }

        return $mail->line(__('partners.mail.access_declined.next'));
    }
}
