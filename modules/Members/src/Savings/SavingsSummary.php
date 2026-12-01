<?php

declare(strict_types=1);

namespace Modules\Members\Savings;

use App\Support\Money\Money;

/**
 * A member's savings: this month, since joining, and month by month (oldest first).
 */
final readonly class SavingsSummary
{
    /**
     * @param  list<SavingsMonth>  $months
     */
    public function __construct(
        public Money $thisMonth,
        public Money $sinceJoining,
        public array $months,
    ) {}
}
