<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

/**
 * One guardrail finding (S5.11): an error blocks sending the deal, a warning
 * is shown. `message` is already in the person's language.
 */
final readonly class Guardrail
{
    public function __construct(
        public string $key,
        public string $field,
        public string $message,
        public bool $error,
    ) {}
}
