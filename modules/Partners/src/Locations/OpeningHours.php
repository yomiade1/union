<?php

declare(strict_types=1);

namespace Modules\Partners\Locations;

use Carbon\CarbonImmutable;

/**
 * A location's weekly opening hours (S4.19, PARTNERS §8). Each day mon … sun
 * holds at most one [open, close] span in 24-hour HH:MM, closing after
 * opening on the same day (no overnight spans); an empty list means closed.
 * Times are Lagos time (WAT).
 */
final readonly class OpeningHours
{
    public const string TIMEZONE = 'Africa/Lagos';

    /** @var list<string> */
    public const array DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /**
     * @param  array<string, list<array{0: string, 1: string}>>  $days  every day of DAYS, in order
     */
    private function __construct(private array $days) {}

    /**
     * Reads stored or typed hours; a missing day is closed.
     *
     * @param  array<array-key, mixed>  $input
     *
     * @throws InvalidHours (an InvalidArgumentException) naming the day
     */
    public static function fromArray(array $input): self
    {
        foreach (array_keys($input) as $day) {
            if (! in_array($day, self::DAYS, true)) {
                throw new InvalidHours(InvalidHours::DAY, (string) $day);
            }
        }

        $days = [];
        foreach (self::DAYS as $day) {
            $spans = $input[$day] ?? [];
            if (! is_array($spans) || ! array_is_list($spans)) {
                throw new InvalidHours(InvalidHours::TIME, $day);
            }
            if (count($spans) > 1) {
                throw new InvalidHours(InvalidHours::SPANS, $day);
            }
            $days[$day] = [];
            foreach ($spans as $span) {
                if (! is_array($span) || count($span) !== 2 || ! self::isTime($span[0] ?? null) || ! self::isTime($span[1] ?? null)) {
                    throw new InvalidHours(InvalidHours::TIME, $day);
                }
                /** @var string $open */
                $open = $span[0];
                /** @var string $close */
                $close = $span[1];
                if ($close <= $open) {
                    throw new InvalidHours(InvalidHours::ORDER, $day);
                }
                $days[$day][] = [$open, $close];
            }
        }

        return new self($days);
    }

    /**
     * Whether a value is a 24-hour HH:MM time.
     */
    public static function isTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    /**
     * @return array<string, list<array{0: string, 1: string}>>
     */
    public function toArray(): array
    {
        return $this->days;
    }

    /**
     * The day's span, or null when closed.
     *
     * @return array{0: string, 1: string}|null
     */
    public function span(string $day): ?array
    {
        return $this->days[$day][0] ?? null;
    }

    public function hasOpenDay(): bool
    {
        foreach ($this->days as $spans) {
            if ($spans !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The span that applies on a Lagos date: the holiday entry when there is one, else the weekly hours.
     *
     * @return array{0: string, 1: string}|null null when closed
     */
    public function spanOn(CarbonImmutable $at, ?HolidayHours $holidays = null): ?array
    {
        $local = $at->setTimezone(self::TIMEZONE);
        $holiday = $holidays?->forDate($local->toDateString());
        if ($holiday !== null) {
            return $holiday['closed'] ? null : [(string) ($holiday['open'] ?? ''), (string) ($holiday['close'] ?? '')];
        }

        return $this->span(self::dayOf($local));
    }

    /**
     * Whether the location is open at a moment (Lagos time). A holiday entry for that date wins over the week.
     */
    public function isOpenAt(CarbonImmutable $at, ?HolidayHours $holidays = null): bool
    {
        $span = $this->spanOn($at, $holidays);
        if ($span === null) {
            return false;
        }
        $time = $at->setTimezone(self::TIMEZONE)->format('H:i');

        return $time >= $span[0] && $time < $span[1];
    }

    /**
     * The week in one line, days with the same hours side by side grouped:
     * "Mon–Fri 8am to 8pm · Sat 9am to 2pm · Sun closed".
     */
    public function summary(): string
    {
        /** @var list<array{days: list<string>, span: array{0: string, 1: string}|null}> $groups */
        $groups = [];
        foreach (self::DAYS as $day) {
            $span = $this->span($day);
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last]['span'] === $span) {
                $groups[$last]['days'][] = $day;

                continue;
            }
            $groups[] = ['days' => [$day], 'span' => $span];
        }

        $parts = [];
        foreach ($groups as $group) {
            $first = (string) __('partners.locations.days_short.'.$group['days'][0]);
            $days = count($group['days']) === 1
                ? $first
                : $first.'–'.__('partners.locations.days_short.'.$group['days'][count($group['days']) - 1]);
            $parts[] = __('partners.locations.summary_part', [
                'days' => $days,
                'hours' => $group['span'] === null ? __('partners.locations.closed_lower') : self::range($group['span']),
            ]);
        }

        return implode(' · ', $parts);
    }

    /**
     * "8am to 8pm" (ui-copy: 12-hour, lower case, no space; "to" between).
     *
     * @param  array{0: string, 1: string}  $span
     */
    public static function range(array $span): string
    {
        return (string) __('partners.locations.span', ['open' => self::time($span[0]), 'close' => self::time($span[1])]);
    }

    /**
     * "8am", "8:30am", "12pm" from "08:00", "08:30", "12:00".
     */
    public static function time(string $time): string
    {
        $at = CarbonImmutable::createFromFormat('H:i', $time, self::TIMEZONE);
        if (! $at instanceof CarbonImmutable) {
            return $time;
        }

        return $at->format($at->minute === 0 ? 'ga' : 'g:ia');
    }

    /**
     * mon … sun for a date.
     */
    public static function dayOf(CarbonImmutable $date): string
    {
        return self::DAYS[$date->dayOfWeekIso - 1];
    }
}
