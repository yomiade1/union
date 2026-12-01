<?php

declare(strict_types=1);

namespace Modules\Partners\Checks;

/**
 * A driver's answer (S4.14, ADR-040). `data` is normalised per type: cac →
 * legal_name, registered_on (Y-m-d), address, company_status, directors (list
 * of {name, role}); tin → tax_name; bank_account → account_name; nin →
 * full_name. `error` is set when unavailable: not_configured, unsupported,
 * cap, timeout, http_5xx, http_{status} or bad_response.
 */
final readonly class CheckResult
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public CheckStatus $status,
        public array $data = [],
        public ?string $providerRef = null,
        public ?string $error = null,
        public int $costKobo = 0,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function found(array $data, ?string $providerRef = null, int $costKobo = 0): self
    {
        return new self(CheckStatus::Found, $data, $providerRef, null, $costKobo);
    }

    public static function notFound(?string $providerRef = null, int $costKobo = 0): self
    {
        return new self(CheckStatus::NotFound, [], $providerRef, null, $costKobo);
    }

    public static function unavailable(string $error): self
    {
        return new self(CheckStatus::Unavailable, error: $error);
    }

    /**
     * The name the answer gives for the type (tax, account or full name), to match against the partner's names.
     */
    public function name(): ?string
    {
        foreach (['tax_name', 'account_name', 'full_name'] as $key) {
            if (isset($this->data[$key]) && is_string($this->data[$key]) && trim($this->data[$key]) !== '') {
                return $this->data[$key];
            }
        }

        return null;
    }
}
