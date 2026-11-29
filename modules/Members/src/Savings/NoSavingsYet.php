<?php

declare(strict_types=1);

namespace Modules\Members\Savings;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Modules\Identity\Models\User;
use Modules\Members\Actions\SubmitStaffNumber;

/**
 * Real figures before purchases and deals exist (M5, M6): every amount is zero.
 * The months are the last six calendar months up to this one, in Lagos time,
 * named in the date locale SetLocale chose for the request.
 */
final class NoSavingsYet implements SavingsSource
{
    public const int MONTHS = 6;

    public function summary(User $user): SavingsSummary
    {
        $now = CarbonImmutable::now(SubmitStaffNumber::TIMEZONE)->startOfMonth();

        $months = [];
        for ($back = self::MONTHS - 1; $back >= 0; $back--) {
            $months[] = new SavingsMonth($now->subMonthsNoOverflow($back)->translatedFormat('M'), Money::kobo(0));
        }

        return new SavingsSummary(Money::kobo(0), Money::kobo(0), $months);
    }
}
