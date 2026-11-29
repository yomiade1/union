<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

use Illuminate\Http\Request;
use Modules\Core\Health\HealthResult;

/**
 * A text message provider (docs/INTEGRATIONS.md §4). Callers never use a driver
 * directly: every send goes through SmsSender.
 */
interface SmsDriver
{
    public function name(): string;

    /**
     * Never throws for a provider refusal: returns sent=false with an error code.
     */
    public function send(SmsMessage $message): SmsResult;

    /**
     * Null when the signature or the body is not valid.
     */
    public function parseDeliveryReport(Request $request): ?SmsDeliveryReport;

    public function health(): HealthResult;
}
