<?php

declare(strict_types=1);

namespace Modules\Core\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The daily list of new and re-opened error groups, for staff who see system health.
 */
final class ErrorDigest extends Notification
{
    /**
     * @param  list<array{class: string, message: string, count: int, reopened: bool}>  $groups
     */
    public function __construct(public readonly array $groups) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(trans_choice('core.mail.error_digest.subject', count($this->groups), ['count' => count($this->groups)]))
            ->line(__('core.mail.error_digest.intro'));

        foreach ($this->groups as $group) {
            $mail->line(__($group['reopened'] ? 'core.mail.error_digest.reopened_row' : 'core.mail.error_digest.new_row', [
                'class' => class_basename($group['class']),
                'message' => $group['message'],
                'count' => $group['count'],
            ]));
        }

        return $mail->action(__('core.mail.error_digest.action'), url('/admin/system-errors'));
    }
}
