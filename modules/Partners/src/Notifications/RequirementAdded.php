<?php

declare(strict_types=1);

namespace Modules\Partners\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Partners\Support\WorkingDays;

/**
 * To the owners of a live partner: we now ask for something new, needed by a
 * date (S4.10, PARTNERS §10). Holds the partner's ulid and name, the task
 * labels and the due date only.
 */
final class RequirementAdded extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $labels
     */
    public function __construct(
        public readonly string $partner,
        public readonly string $name,
        public readonly array $labels,
        public readonly ?string $dueAt,
    ) {
        $this->onQueue('messages');
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('partners.mail.requirement_added.subject', ['partner' => $this->name]))
            ->line(__('partners.mail.requirement_added.intro', ['partner' => $this->name]));
        foreach ($this->labels as $label) {
            $mail->line('• '.$label);
        }
        if ($this->dueAt !== null) {
            $mail->line(__('partners.mail.requirement_added.due', ['date' => self::date($this->dueAt)]));
        }

        return $mail;
    }

    /**
     * @return array{partner: string, name: string, labels: list<string>, due_at: string|null}
     */
    public function toArray(object $notifiable): array
    {
        return ['partner' => $this->partner, 'name' => $this->name, 'labels' => $this->labels, 'due_at' => $this->dueAt];
    }

    private static function date(string $iso): string
    {
        return CarbonImmutable::parse($iso)->setTimezone(WorkingDays::TIMEZONE)->translatedFormat('l j F Y');
    }
}
