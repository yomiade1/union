<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Staff approved or declined a change a live partner asked for (S5.07,
 * partners.change_request.decided): mail and database to the people who manage
 * the business. Holds what changed by label and the decline note written for
 * the partner; never the values.
 */
final class ChangeRequestDecided extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $items
     */
    public function __construct(
        public readonly string $partner,
        public readonly string $business,
        public readonly bool $approved,
        public readonly array $items,
        public readonly ?string $note = null,
    ) {
        $this->onQueue('messages');
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $decision = __('partners.changes.decision.'.($this->approved ? 'approved' : 'declined'));
        $mail = (new MailMessage)
            ->subject(__('partners.mail.change_decided.subject', ['business' => $this->business, 'decision' => $decision]))
            ->line(__('partners.mail.change_decided.'.($this->approved ? 'approved' : 'declined')));
        foreach ($this->items as $item) {
            $mail->line('• '.$item);
        }
        if (! $this->approved && $this->note !== null) {
            $mail->line(__('partners.mail.change_decided.note', ['note' => $this->note]));
        }

        return $mail->action(__('partners.mail.change_decided.action'), route('filament.partner.pages.home', ['tenant' => $this->partner]));
    }

    /**
     * @return array{partner: string, approved: bool, items: list<string>}
     */
    public function toArray(object $notifiable): array
    {
        return ['partner' => $this->partner, 'approved' => $this->approved, 'items' => $this->items];
    }
}
