<?php

declare(strict_types=1);

namespace Modules\Members\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Orgs\Support\NigerianStates;

/**
 * To staff who review union applications: a member could not find their union
 * (S3.01). Holds the union name and state only, never who asked.
 */
final class UnionSuggested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $union, public readonly ?string $state, public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $intro = $this->state === null
            ? __('members.mail.union_suggested.intro_no_state', ['union' => $this->union])
            : __('members.mail.union_suggested.intro', ['union' => $this->union, 'state' => NigerianStates::name($this->state)]);

        return (new MailMessage)
            ->subject(__('members.mail.union_suggested.subject', ['union' => $this->union]))
            ->line($intro)
            ->line(__('members.mail.union_suggested.outro'))
            ->action(__('members.mail.union_suggested.action'), $this->url);
    }

    /**
     * @return array{union: string, state: ?string}
     */
    public function toArray(object $notifiable): array
    {
        return ['union' => $this->union, 'state' => $this->state];
    }
}
