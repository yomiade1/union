<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

use Illuminate\Notifications\Notification;

/**
 * Laravel notification channel: the notification's toSms($notifiable) text goes to
 * $notifiable->routeNotificationFor('sms'), an E.164 number. No number, no message.
 */
final readonly class SmsChannel
{
    public function __construct(private SmsSender $sender) {}

    public function send(object $notifiable, Notification $notification): ?SmsResult
    {
        if (! method_exists($notifiable, 'routeNotificationFor') || ! method_exists($notification, 'toSms')) {
            return null;
        }

        $to = $notifiable->routeNotificationFor('sms', $notification);
        if (! is_string($to) || $to === '') {
            return null;
        }

        $text = $notification->toSms($notifiable);
        if (! is_string($text)) {
            return null;
        }

        return $this->sender->send($to, $text, SmsRoute::Transactional);
    }
}
