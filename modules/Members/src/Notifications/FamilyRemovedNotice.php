<?php

declare(strict_types=1);

namespace Modules\Members\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Identity\Models\User;
use Modules\Members\Models\Member;
use Modules\Members\Support\FirstName;
use Modules\Messaging\Sms\SmsChannel;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Type `members.family.removed` (S3.18): tells a family user the member removed
 * them. Account message on `database` and `SmsChannel`, no link. Holds the member id.
 */
final class FamilyRemovedNotice extends Notification implements ShouldQueue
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
        $user = Member::query()->withoutGlobalScope(OrgScope::class)->with('user')->find($this->memberId)?->user;

        return (string) __('members.sms.family_removed', [
            'name' => $user === null ? '' : (FirstName::of($user) ?? ''),
        ], $notifiable instanceof User ? $notifiable->locale : null);
    }

    /**
     * @return array{type: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'members.family.removed'];
    }
}
