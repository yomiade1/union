<?php

declare(strict_types=1);

namespace Modules\Identity\Codes;

use LogicException;

/**
 * The WhatsApp sender until one is set up (M8): never available.
 */
final class UnavailableWhatsAppCodeSender implements WhatsAppCodeSender
{
    public function available(): bool
    {
        return false;
    }

    public function send(string $toE164, string $code, string $locale): bool
    {
        throw new LogicException('No WhatsApp sender is set up.');
    }
}
