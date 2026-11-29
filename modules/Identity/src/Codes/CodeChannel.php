<?php

declare(strict_types=1);

namespace Modules\Identity\Codes;

/**
 * How a sign-in code is sent.
 */
enum CodeChannel: string
{
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';
}
