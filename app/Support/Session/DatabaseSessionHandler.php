<?php

declare(strict_types=1);

namespace App\Support\Session;

use Illuminate\Session\DatabaseSessionHandler as BaseHandler;

/**
 * The framework's database session handler, storing the browser's User-Agent
 * header in the `ua` column (AGENTS.md rule 1) instead of the framework default.
 */
final class DatabaseSessionHandler extends BaseHandler
{
    /**
     * @param  array<string, mixed>  $payload
     */
    protected function addRequestInformation(&$payload): static
    {
        if ($this->container?->bound('request') === true) {
            $payload = array_merge($payload, [
                'ip_address' => $this->ipAddress(),
                'ua' => $this->userAgent(),
            ]);
        }

        return $this;
    }
}
