<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

/**
 * What a driver did with one message. A refusal is a result, not an exception.
 * Errors are short codes: not_configured, timeout, http_5xx, http_{status}, no_message_id.
 */
final readonly class SmsResult
{
    public function __construct(
        public bool $sent,
        public ?string $providerRef = null,
        public ?string $error = null,
    ) {}

    public static function sent(string $providerRef): self
    {
        return new self(true, $providerRef);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, $error);
    }

    /**
     * A failure that may succeed if tried again later.
     */
    public function isRetryable(): bool
    {
        return ! $this->sent && in_array($this->error, ['timeout', 'http_5xx'], true);
    }
}
