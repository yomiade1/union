<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Orgs\Support\NigerianStates;

/**
 * To staff who review partner applications: a business has applied (S4.05).
 * Holds the partner's ulid, trading name, type and state only, never contact details.
 */
final class PartnerApplicationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $partner,
        public readonly string $name,
        public readonly string $type,
        public readonly string $state,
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
        return (new MailMessage)
            ->subject(__('partners.mail.received.subject', ['name' => $this->name]))
            ->line(__('partners.mail.received.intro', [
                'name' => $this->name,
                'type' => __('partners.terms.partner_type.'.$this->type),
                'state' => NigerianStates::name($this->state),
            ]));
    }

    /**
     * @return array{partner: string, name: string, type: string, state: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['partner' => $this->partner, 'name' => $this->name, 'type' => $this->type, 'state' => $this->state];
    }
}
