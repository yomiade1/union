<?php

declare(strict_types=1);

namespace Modules\Partners\Checks;

use Modules\Partners\Enums\CacType;

/**
 * What a check looks up (S4.14): the normalised number (RC, BN or IT number,
 * TIN, 10-digit account number or NIN), the CAC registration kind, the bank
 * code for an account, and the name to match the answer against. Never logged.
 */
final readonly class CheckInput
{
    public function __construct(
        public string $number,
        public ?CacType $cacType = null,
        public ?string $bankCode = null,
        public ?string $name = null,
    ) {}
}
