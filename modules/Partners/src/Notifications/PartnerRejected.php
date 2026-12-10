<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Partners\Enums\RejectReason;

/**
 * A partner was not accepted (S5.05, partners.review.rejected): mail to the
 * contact email, mail and database to its active Partner owners. Holds the
 * partner's ulid, the reason, the reviewer's message and the date it can
 * start again; the database entry leaves the message out.
 */
final class PartnerRejected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $partner,
        public readonly string $business,
        public readonly string $reason,
        public readonly string $message,
        public readonly string $reapplyOn,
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
            ->subject(__('partners.mail.rejected.subject', ['business' => $this->business]))
            ->line(__('partners.mail.rejected.reason', ['reason' => RejectReason::from($this->reason)->label()]))
            ->line($this->message)
            ->line(__('partners.review.start_again_on', ['date' => CarbonImmutable::parse($this->reapplyOn)->translatedFormat('j F Y')]));
        $support = brand('support_email');
        if (is_string($support) && $support !== '') {
            $mail->line(__('partners.mail.rejected.ask', ['email' => $support]));
        }

        return $mail->action(__('partners.mail.rejected.action'), route('filament.partner.pages.home', ['tenant' => $this->partner]));
    }

    /**
     * @return array{partner: string, reason: string, reapply_on: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['partner' => $this->partner, 'reason' => $this->reason, 'reapply_on' => $this->reapplyOn];
    }
}
