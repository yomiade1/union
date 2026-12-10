<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A reviewer asked a partner for changes (S5.06, partners.review.changes_requested):
 * mail to the contact email, mail and database to the people who manage the
 * business. Holds the labels of what to change, never the reviewer's notes:
 * those are read in the partner portal.
 */
final class ChangesRequested extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $items
     */
    public function __construct(
        public readonly string $partner,
        public readonly string $business,
        public readonly array $items,
    ) {
        $this->onQueue('messages');
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? ['mail'] : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('partners.mail.changes_requested.subject'))
            ->line(__('partners.mail.changes_requested.intro', ['business' => $this->business]));
        foreach ($this->items as $item) {
            $mail->line('• '.$item);
        }

        return $mail->line(__('partners.mail.changes_requested.open'))
            ->action(__('partners.mail.changes_requested.action'), route('filament.partner.pages.home', ['tenant' => $this->partner]));
    }

    /**
     * @return array{partner: string, items: list<string>}
     */
    public function toArray(object $notifiable): array
    {
        return ['partner' => $this->partner, 'items' => $this->items];
    }
}
