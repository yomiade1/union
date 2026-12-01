<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Working days in Lagos, Monday to Friday (S4.10): review due dates. Public
 * holidays are not skipped until business hours arrive with the helpdesk (M9).
 */
final class WorkingDays
{
    public const string TIMEZONE = 'Africa/Lagos';

    /** The time of day a working-day deadline falls. */
    public const int END_HOUR = 17;

    /**
     * $days working days after $from, at 17:00 Lagos time on that day. A day
     * counts only if it is a weekday after the day of $from.
     */
    public static function add(CarbonInterface $from, int $days): CarbonImmutable
    {
        $day = CarbonImmutable::instance($from)->setTimezone(self::TIMEZONE)->startOfDay();
        $left = max(0, $days);
        while ($left > 0) {
            $day = $day->addDay();
            if (! $day->isWeekend()) {
                $left--;
            }
        }

        return $day->setTime(self::END_HOUR, 0);
    }
}
