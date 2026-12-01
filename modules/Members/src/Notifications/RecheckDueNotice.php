<?php

declare(strict_types=1);

namespace Modules\Members\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Identity\Models\User;
use Modules\Members\Models\Member;
use Modules\Messaging\Sms\SmsChannel;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Tells a confirmed member their union is checking their membership again; the card still works (account message) (S3.16). The text has no link (THREAT-MODEL T17). Holds the member id only.
 */
final class RecheckDueNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $memberId)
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
        $union = Member::query()->withoutGlobalScope(OrgScope::class)->with('union')->find($this->memberId)?->union;

        return (string) __('members.sms.recheck_due', ['union' => $union->name ?? ''], $notifiable instanceof User ? $notifiable->locale : null);
    }

    /**
     * @return array{member: string|null}
     */
    public function toArray(object $notifiable): array
    {
        return ['member' => Member::query()->withoutGlobalScope(OrgScope::class)->whereKey($this->memberId)->value('ulid')];
    }
}
