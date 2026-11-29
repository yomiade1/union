<?php

declare(strict_types=1);

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;
use Modules\Messaging\Sms\SmsChannel;
use Modules\Messaging\Sms\SmsMessage;

final class SmsChannelTestNotification extends Notification
{
    /** @return list<class-string> */
    public function via(object $notifiable): array
    {
        return [SmsChannel::class];
    }

    public function toSms(object $notifiable): string
    {
        return 'Your code is 123456';
    }
}

it('sends a notification with toSms to routeNotificationForSms', function () {
    Notifications::route('sms', '+2348034127756')->notify(new SmsChannelTestNotification);

    $this->fakeSms()->assertSentTo('+2348034127756', fn (SmsMessage $message): bool => $message->text === 'Your code is 123456');
});

it('sends nothing when the notifiable has no number', function () {
    (new AnonymousNotifiable)->notify(new SmsChannelTestNotification);

    $this->fakeSms()->assertNothingSent();
});
