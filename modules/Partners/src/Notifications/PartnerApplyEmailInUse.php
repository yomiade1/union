<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Filament\Facades\Filament;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * partners.apply.email_in_use: to the owner of an email someone used on the
 * partner application (M4 close review): the applicant is shown the same page
 * as a new applicant, so the account holder learns it here instead. A partner
 * account gets a sign-in link; any other kind of account a neutral note that
 * the email cannot be used to apply. Sent on demand to the address.
 */
final class PartnerApplyEmailInUse extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly bool $partnerAccount)
    {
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
        $brand = ['brand' => brand('name')];
        $mail = (new MailMessage)->subject(__('partners.mail.email_in_use.subject', $brand));

        if ($this->partnerAccount) {
            return $mail->line(__('partners.mail.email_in_use.partner', $brand))
                ->action(__('partners.mail.email_in_use.sign_in'), Filament::getPanel('partner')?->getLoginUrl() ?? url('/partner/login'))
                ->line(__('partners.mail.email_in_use.not_you'));
        }

        return $mail->line(__('partners.mail.email_in_use.other', $brand))
            ->line(__('partners.mail.email_in_use.not_you'));
    }
}
