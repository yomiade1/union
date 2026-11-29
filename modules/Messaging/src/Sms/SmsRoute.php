<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

/**
 * Transactional messages (sign-in codes, receipts) go by the provider's DND route;
 * marketing messages go by the ordinary route and are not sent to DND numbers.
 */
enum SmsRoute: string
{
    case Transactional = 'transactional';
    case Marketing = 'marketing';
}
