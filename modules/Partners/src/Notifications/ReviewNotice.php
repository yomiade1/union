<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Partners\Actions\PublishAgreement;

/**
 * A notice to staff about a review round (S5.03): mail and database, queued on
 * `messages`. Holds the round's ulid, the business name, its type label and the
 * due time only.
 */
abstract class ReviewNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $review,
        public readonly string $business,
        public readonly string $type,
        public readonly string $due,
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
        $words = ['business' => $this->business, 'type' => $this->type, 'due' => $this->formattedDue()];

        return (new MailMessage)
            ->subject(__('partners.mail.'.$this->key().'.subject', $words))
            ->line(__('partners.mail.'.$this->key().'.line', $words))
            ->action(__('partners.mail.'.$this->key().'.action'), route('filament.admin.resources.partners.reviews.index'));
    }

    /**
     * @return array{review: string, business: string, type: string, due: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['review' => $this->review, 'business' => $this->business, 'type' => $this->type, 'due' => $this->due];
    }

    /** The lang key under partners.mail. */
    abstract protected function key(): string;

    private function formattedDue(): string
    {
        return CarbonImmutable::parse($this->due)->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j M Y, H:i');
    }
}
