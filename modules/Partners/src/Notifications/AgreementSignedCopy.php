<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Modules\Core\Media\Media;
use Modules\Partners\Actions\PublishAgreement;

/**
 * The PDF copy of a signed partner agreement (S4.23, partners.agreement.signed,
 * ADR-042): mail only, queued on `messages`, to the signer and the partner's
 * contact email, with the file attached as partner-agreement-{version}.pdf
 * (read from the private disk when the mail is sent).
 */
final class AgreementSignedCopy extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Media $media,
        public readonly string $version,
        public readonly CarbonImmutable $signedAt,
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
            ->subject(__('partners.mail.agreement_signed.subject'))
            ->line(__('partners.mail.agreement_signed.line', ['date' => $this->signedAt->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j F Y')]))
            ->attach(Attachment::fromStorageDisk($this->media->disk, $this->media->path)
                ->as(self::fileName($this->version))
                ->withMime('application/pdf'));
    }

    public static function fileName(string $version): string
    {
        return 'partner-agreement-'.$version.'.pdf';
    }
}
