<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A partner was approved and is live (S5.05, partners.live): mail to the contact
 * email, mail and database to its active Partner owners. Holds the partner's
 * ulid and trading name only.
 */
final class PartnerLive extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $partner,
        public readonly string $business,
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
        return (new MailMessage)
            ->subject(__('partners.mail.live.subject', ['brand' => brand('name')]))
            ->line(__('partners.live.title'))
            ->line(__('partners.live.steps.sticker'))
            ->line(__('partners.live.steps.cashiers'))
            ->line(__('partners.live.steps.deal'))
            ->action(__('partners.mail.live.action'), route('filament.partner.pages.home', ['tenant' => $this->partner]));
    }

    /**
     * @return array{partner: string, business: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['partner' => $this->partner, 'business' => $this->business];
    }
}
