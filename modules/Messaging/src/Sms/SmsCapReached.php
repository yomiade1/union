<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

use RuntimeException;

final class SmsCapReached extends RuntimeException
{
    public static function forToday(int $cap): self
    {
        return new self("Today's limit of {$cap} text messages has been reached.");
    }
}
