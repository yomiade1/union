<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Agreements\AgreementText;
use Modules\Partners\Models\Agreement;

/**
 * A new version of the partner agreement is coming (S4.22,
 * partners.agreement.updated, PARTNERS §5 Stage 4): mail and database,
 * queued on `messages`, to the owners of a partner that signed an earlier
 * version. Says when it starts and what changed (in the reader's language,
 * English when not written), and asks them to sign it before then when the
 * version must be signed again.
 */
final class AgreementUpdated extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly Agreement $agreement, public readonly string $partner)
    {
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
        $date = $this->date();
        $mail = (new MailMessage)
            ->subject(__('partners.mail.agreement_updated.subject', ['date' => $date]))
            ->line(__('partners.mail.agreement_updated.intro', ['version' => $this->agreement->version, 'date' => $date]));
        foreach (preg_split('/\n\s*\n/', AgreementText::changesFor($this->agreement, app()->getLocale())) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $mail->line(trim($paragraph));
            }
        }
        if ($this->agreement->requires_resign) {
            $mail->line(__('partners.mail.agreement_updated.resign', ['date' => $date]));
        }

        return $mail->action(__('partners.mail.agreement_updated.action'), route('filament.partner.pages.home', ['tenant' => $this->partner]));
    }

    /**
     * @return array{partner: string, agreement: string, version: string, effective_at: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'partner' => $this->partner,
            'agreement' => $this->agreement->ulid,
            'version' => $this->agreement->version,
            'effective_at' => $this->agreement->effective_at->toIso8601String(),
        ];
    }

    private function date(): string
    {
        return $this->agreement->effective_at->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j F Y');
    }
}
