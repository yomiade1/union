<?php

declare(strict_types=1);

namespace Modules\Members\Notifications;

use Illuminate\Notifications\Notification;
use Modules\Identity\Models\User;
use Modules\Messaging\Jobs\SendSms;

/**
 * "Sign in within 30 days or we will delete it" (S3.21, account message). The
 * database row is written at once, because it is the record that the person
 * was warned (WarnAndRemoveInactiveAccounts reads it); the text goes out on
 * the `messages` queue through SendSms. No link in the text (THREAT-MODEL T17).
 */
final class InactiveAccountWarning extends Notification
{
    public static function send(User $user): void
    {
        $warning = new self;
        $user->notifyNow($warning);

        $to = $user->phone_e164;
        if (is_string($to) && $to !== '') {
            SendSms::dispatch($to, $warning->toSms($user))->onQueue('messages');
        }
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toSms(object $notifiable): string
    {
        return (string) __('members.sms.inactive_warning', [], $notifiable instanceof User ? $notifiable->locale : null);
    }

    /**
     * @return array<string, never>
     */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
