<?php

declare(strict_types=1);

namespace Modules\Offers\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Staff decided on a deal (S5.14, offers.offer.decided): live, scheduled,
 * returned with a note, or rejected. Mail and database to the people who
 * manage the partner's deals.
 */
final class OfferDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $partner,
        public readonly string $offer,
        public readonly string $title,
        public readonly string $decision,
        public readonly ?string $startsAt = null,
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
        $date = $this->startsAt === null ? '' : CarbonImmutable::parse($this->startsAt)->setTimezone('Africa/Lagos')->translatedFormat('j M Y, g:ia');
        $mail = (new MailMessage)->subject(__('offers.mail.decided.'.$this->decision, ['title' => $this->title, 'date' => $date]));
        if ($this->note !== null) {
            $mail->line(__('offers.mail.decided.note', ['note' => $this->note]));
        }

        return $mail->action(__('offers.mail.decided.action'), route('filament.partner.resources.deals.index', ['tenant' => $this->partner]));
    }

    /**
     * @return array{partner: string, offer: string, decision: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['partner' => $this->partner, 'offer' => $this->offer, 'decision' => $this->decision];
    }
}
