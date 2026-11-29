<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

/**
 * A provider's report on one message. Status is delivered, failed or unknown.
 */
final readonly class SmsDeliveryReport
{
    public const string DELIVERED = 'delivered';

    public const string FAILED = 'failed';

    public const string UNKNOWN = 'unknown';

    public function __construct(
        public string $providerRef,
        public string $status,
    ) {}
}
