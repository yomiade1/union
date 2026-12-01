<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To a partner's owners: someone asked to join the team (S4.07). Holds the
 * person's name and masked email only, and a link to Team requests.
 */
final class PartnerAccessRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $partner,
        public readonly string $partnerName,
        public readonly string $name,
        public readonly string $email,
        public readonly string $url,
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
            ->subject(__('partners.mail.access_requested.subject', ['partner' => $this->partnerName]))
            ->line(__('partners.mail.access_requested.intro', ['name' => $this->name, 'email' => $this->email, 'partner' => $this->partnerName]))
            ->action(__('partners.mail.access_requested.action'), $this->url);
    }

    /**
     * @return array{partner: string, name: string, email: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['partner' => $this->partner, 'name' => $this->name, 'email' => $this->email, 'url' => $this->url];
    }
}
