<?php

declare(strict_types=1);

namespace Modules\Members\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Identity\Models\User;
use Modules\Members\Models\DataRequest;
use Modules\Messaging\Sms\SmsChannel;

/**
 * Tells a person their data file is ready (account message) (S3.20). No link in
 * the text (THREAT-MODEL T17): they open the app. Holds the request id only.
 */
final class DataExportReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $requestId, public readonly int $days)
    {
        $this->onQueue('messages');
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
        return (string) __('members.sms.export_ready', ['days' => $this->days], $notifiable instanceof User ? $notifiable->locale : null);
    }

    /**
     * @return array{request: string|null}
     */
    public function toArray(object $notifiable): array
    {
        return ['request' => DataRequest::query()->whereKey($this->requestId)->value('ulid')];
    }
}
