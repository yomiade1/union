<?php

declare(strict_types=1);

namespace Modules\Members\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Members\Models\Dependant;
use Modules\Members\Support\FirstName;
use Modules\Messaging\Sms\SmsChannel;

/**
 * Type `members.family.invited` (S3.18): tells the number a member added that they
 * can sign in with it. Sent on demand to the number (it is not stored), so the
 * queued job is encrypted. The text names the member by first name and the app's
 * host only: no link path (THREAT-MODEL T17). Holds the dependant id.
 */
final class FamilyInvitedNotice extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $dependantId)
    {
        $this->onQueue('messages');
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return [SmsChannel::class];
    }

    public function toSms(object $notifiable): ?string
    {
        $user = Dependant::query()->with('member.user')->find($this->dependantId)?->member?->user;
        if ($user === null) {
            return null;
        }

        return (string) __('members.sms.family_invited', [
            'name' => FirstName::of($user) ?? '',
            'host' => self::host(),
        ], $user->locale);
    }

    /**
     * The app's host name as text, from app.url (no scheme, no path).
     */
    public static function host(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }
}
