<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Enums\UserStatus;
use Modules\Messaging\Notifications\SmsDailyCapReached;
use Modules\Messaging\Sms\SmsCapReached;
use Modules\Messaging\Sms\SmsSender;

it('tells staff who see system health once a day when the cap is reached', function () {
    Notification::fake();
    $watcher = $this->staff(['core.health.view']);
    $suspended = $this->staff(['core.health.view'], ['status' => UserStatus::Suspended]);
    $other = $this->staff(['core.settings.manage']);
    app(UpdateSetting::class)->handle('system', 'messaging.sms.daily_cap', 1);
    $sender = app(SmsSender::class);

    $sender->send('+2348034127756', 'One');
    foreach (range(1, 3) as $try) {
        expect(fn () => $sender->send('+2348034127756', 'More'))->toThrow(SmsCapReached::class);
    }

    Notification::assertSentToTimes($watcher, SmsDailyCapReached::class, 1);
    Notification::assertNotSentTo([$suspended, $other], SmsDailyCapReached::class);
    $notification = Notification::sent($watcher, SmsDailyCapReached::class)->first();
    expect($notification->via($watcher))->toBe(['mail', 'database'])
        ->and($notification->toMail($watcher)->subject)->toBe(__('messaging.notifications.cap_reached.subject'))
        ->and($notification->toArray($watcher))->toBe(['cap' => 1]);

    // The next day starts a new count and a new notice.
    $this->travel(1)->days();
    $sender->send('+2348034127756', 'One');
    expect(fn () => $sender->send('+2348034127756', 'More'))->toThrow(SmsCapReached::class);
    Notification::assertSentToTimes($watcher, SmsDailyCapReached::class, 2);
});
