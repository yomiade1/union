<?php

declare(strict_types=1);

namespace Modules\Identity\Codes;

/**
 * Sends a sign-in code by WhatsApp. M8 binds the real sender; until then
 * UnavailableWhatsAppCodeSender is bound and WhatsApp codes are refused.
 */
interface WhatsAppCodeSender
{
    public function available(): bool;

    /**
     * False when the provider did not take the message.
     */
    public function send(string $toE164, string $code, string $locale): bool;
}
