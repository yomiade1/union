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
 * Tells a person staff answered their data request (account message) (S3.20).
 * The reply itself is on Me → Your data; the text has no link (THREAT-MODEL T17).
 */
final class DataRequestAnswered extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $requestId)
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
        return (string) __('members.sms.request_answered', [], $notifiable instanceof User ? $notifiable->locale : null);
    }

    /**
     * @return array{request: string|null}
     */
    public function toArray(object $notifiable): array
    {
        return ['request' => DataRequest::query()->whereKey($this->requestId)->value('ulid')];
    }
}
