<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms;

use InvalidArgumentException;

/**
 * One text message to one number. The number is E.164 (+2348034127756); the
 * callers parse it with App\Support\Phone\PhoneNumber.
 */
final readonly class SmsMessage
{
    public const string E164 = '/^\+[1-9][0-9]{7,14}$/';

    public const int MAX_LENGTH = 480;

    public function __construct(
        public string $to,
        public string $text,
        public SmsRoute $route = SmsRoute::Transactional,
    ) {
        if (preg_match(self::E164, $to) !== 1) {
            throw new InvalidArgumentException('A text message needs a number in E.164 form.');
        }

        $length = mb_strlen($text);
        if ($length < 1 || $length > self::MAX_LENGTH) {
            throw new InvalidArgumentException('A text message must have 1 to '.self::MAX_LENGTH.' characters.');
        }
    }
}
