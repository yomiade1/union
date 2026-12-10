<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

/**
 * What the guardrails found (S5.11, PTR-05).
 */
final readonly class GuardrailResult
{
    /**
     * @param  list<Guardrail>  $errors
     * @param  list<Guardrail>  $warnings
     */
    public function __construct(public array $errors, public array $warnings) {}

    public function passes(): bool
    {
        return $this->errors === [];
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_map(fn (Guardrail $g): string => $g->key, [...$this->errors, ...$this->warnings]);
    }
}
