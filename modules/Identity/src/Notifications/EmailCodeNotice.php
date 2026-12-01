<?php

declare(strict_types=1);

namespace Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Identity\Models\User;

/**
 * The code that confirms a person's email address (S4.06). Queued on
 * `critical`, and encrypted, because the job holds the plain code.
 */
final class EmailCodeNotice extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $code, public readonly int $minutes)
    {
        $this->onQueue('critical');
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
        $locale = $notifiable instanceof User ? $notifiable->locale : null;

        return (new MailMessage)
            ->subject((string) __('identity.email_code.subject', ['brand' => brand('name')], $locale))
            ->line((string) __('identity.email_code.line', ['value' => $this->code, 'minutes' => $this->minutes], $locale));
    }
}
