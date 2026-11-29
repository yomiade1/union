<?php

declare(strict_types=1);

namespace Modules\Messaging\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Messaging\Sms\SmsCapReached;
use Modules\Messaging\Sms\SmsNotConfigured;
use Modules\Messaging\Sms\SmsRoute;
use Modules\Messaging\Sms\SmsSender;
use Modules\Messaging\Sms\SmsSendFailed;

/**
 * Sends one text message from the queue. Encrypted, because the text can hold a
 * sign-in code. The caller picks the queue. Only a timeout or a provider 5xx is
 * tried again; any other failure ends the job.
 */
final class SendSms implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(
        public readonly string $to,
        public readonly string $text,
        public readonly SmsRoute $route = SmsRoute::Transactional,
    ) {}

    public function handle(SmsSender $sender): void
    {
        try {
            $result = $sender->send($this->to, $this->text, $this->route);
        } catch (SmsNotConfigured|SmsCapReached $e) {
            $this->fail($e);

            return;
        }

        if ($result->isRetryable()) {
            throw SmsSendFailed::retryable((string) $result->error);
        }
    }
}
