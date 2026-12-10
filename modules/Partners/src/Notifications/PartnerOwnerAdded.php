<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Someone became a Partner owner (S5.08, partners.team.owner_added, PARTNERS
 * §11 "New owner"): a security email to every other active owner and the
 * contact email. Mail only.
 */
final class PartnerOwnerAdded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $partner,
        public readonly string $business,
        public readonly string $name,
        public readonly string $by,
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
            ->subject(__('partners.mail.owner_added.subject', ['name' => $this->name, 'business' => $this->business]))
            ->line(__('partners.mail.owner_added.line', ['name' => $this->name, 'business' => $this->business, 'by' => $this->by]))
            ->line(__('partners.mail.owner_added.not_you'))
            ->action(__('partners.mail.owner_added.action'), route('filament.partner.pages.team', ['tenant' => $this->partner]));
    }
}
