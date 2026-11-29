<?php

declare(strict_types=1);

namespace Modules\Core\Health;

/**
 * The outcome of one health check: a status, a message lang key (with its
 * replacements) and numbers for the health page.
 */
final readonly class HealthResult
{
    /**
     * @param  array<string, scalar|null>  $metrics  also the replacements for the message
     */
    public function __construct(
        public HealthStatus $status,
        public string $message,
        public array $metrics = [],
    ) {}

    /**
     * @param  array<string, scalar|null>  $metrics
     */
    public static function ok(string $message, array $metrics = []): self
    {
        return new self(HealthStatus::Ok, $message, $metrics);
    }

    /**
     * @param  array<string, scalar|null>  $metrics
     */
    public static function warning(string $message, array $metrics = []): self
    {
        return new self(HealthStatus::Warning, $message, $metrics);
    }

    /**
     * @param  array<string, scalar|null>  $metrics
     */
    public static function failed(string $message, array $metrics = []): self
    {
        return new self(HealthStatus::Failed, $message, $metrics);
    }

    public function text(): string
    {
        return (string) __($this->message, array_map(fn (mixed $value): string => (string) $value, $this->metrics));
    }

    /**
     * @return array{status: string, message: string, metrics: array<string, scalar|null>}
     */
    public function toArray(): array
    {
        return ['status' => $this->status->value, 'message' => $this->message, 'metrics' => $this->metrics];
    }

    /**
     * @param  array{status: string, message: string, metrics: array<string, scalar|null>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(HealthStatus::from($data['status']), $data['message'], $data['metrics']);
    }
}
