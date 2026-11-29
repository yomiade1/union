<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

use RuntimeException;

/**
 * Thrown by the SendSms job for a failure worth another try, so the queue retries it.
 */
final class SmsSendFailed extends RuntimeException
{
    public static function retryable(string $error): self
    {
        return new self("The text message was not sent ({$error}); it will be tried again.");
    }
}
