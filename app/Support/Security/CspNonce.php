<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * One random 128-bit nonce per request, for the Content-Security-Policy and
 * every script tag the page renders (bound as a scoped singleton).
 */
final class CspNonce
{
    private ?string $value = null;

    public function value(): string
    {
        return $this->value ??= base64_encode(random_bytes(16));
    }
}
