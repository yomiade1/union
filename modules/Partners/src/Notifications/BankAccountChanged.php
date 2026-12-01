<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The bank account of a partner was changed (S4.17, partners.bank_account.changed,
 * category security, ADR-043, THREAT-MODEL T12): mail, queued on `messages`, to
 * everyone who can change it at the partner and to the contact email. Holds the
 * business name, the bank name and the last 4 digits only.
 */
final class BankAccountChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $business,
        public readonly string $bank,
        public readonly string $last4,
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
            ->subject(__('partners.mail.bank_account.subject', ['business' => $this->business]))
            ->line(__('partners.mail.bank_account.line', ['business' => $this->business, 'bank' => $this->bank, 'last4' => $this->last4]));
    }
}
