<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

/**
 * The answer to "can this person use this deal here, now?" (S5.11).
 */
final readonly class UseCheck
{
    private function __construct(public ?UseRefusal $refusal) {}

    public static function ok(): self
    {
        return new self(null);
    }

    public static function refuse(UseRefusal $refusal): self
    {
        return new self($refusal);
    }

    public function allowed(): bool
    {
        return $this->refusal === null;
    }
}
