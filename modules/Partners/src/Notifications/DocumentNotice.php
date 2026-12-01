<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A partner document expires soon or has expired (S4.13): mail and database,
 * queued on `messages`, to the people who manage the business. Holds the
 * partner's ulid, the task label and the expiry date (Y-m-d) only.
 */
abstract class DocumentNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $partner,
        public readonly string $label,
        public readonly string $date,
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
            ->subject($this->subject())
            ->line(__('partners.mail.document.line'))
            ->action(__('partners.mail.document.action'), route('filament.partner.pages.home', ['tenant' => $this->partner]));
    }

    /**
     * @return array{partner: string, label: string, date: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['partner' => $this->partner, 'label' => $this->label, 'date' => $this->date];
    }

    abstract protected function subject(): string;

    protected function formattedDate(): string
    {
        return CarbonImmutable::parse($this->date)->translatedFormat('j F Y');
    }
}
