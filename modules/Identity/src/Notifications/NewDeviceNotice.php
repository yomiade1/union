<?php

declare(strict_types=1);

namespace Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Messaging\Sms\SmsChannel;

/**
 * Tells a member their account was signed in on a new device (MEM-11). The text
 * message has no link (THREAT-MODEL T17); it says where to sign out instead.
 */
final class NewDeviceNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** Times are shown in West Africa Time (ui-copy.md §5). */
    public const string TIMEZONE = 'Africa/Lagos';

    public function __construct(public readonly string $deviceUlid, public readonly string $deviceName, public readonly Carbon $at)
    {
        $this->onQueue('messages');
    }

    public static function for(Device $device): self
    {
        return new self($device->ulid, $device->displayName(), $device->last_seen_at);
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', SmsChannel::class];
    }

    public function toSms(object $notifiable): string
    {
        $time = $this->at->copy()->setTimezone(self::TIMEZONE);
        $locale = $notifiable instanceof User ? $notifiable->locale : null;

        return (string) __('identity.sms.new_device', [
            'device' => $this->deviceName,
            'time' => $time->format($time->minute === 0 ? 'ga' : 'g:ia'),
        ], $locale);
    }

    /**
     * @return array{device: string, label: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['device' => $this->deviceUlid, 'label' => $this->deviceName];
    }
}
