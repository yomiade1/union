<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

use RuntimeException;

final class SmsNotConfigured extends RuntimeException
{
    public static function fakeInProduction(): self
    {
        return new self('The test text message driver cannot be used in production. Choose a provider in Settings → Messaging.');
    }
}
