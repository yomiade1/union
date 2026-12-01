<?php

declare(strict_types=1);

namespace Modules\Members\Savings;

use App\Support\Money\Money;

/**
 * One month of savings: its short name in the app locale and the amount saved.
 */
final readonly class SavingsMonth
{
    public function __construct(
        public string $label,
        public Money $saved,
    ) {}
}
