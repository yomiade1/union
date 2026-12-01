<?php

declare(strict_types=1);

namespace Modules\Partners\Locations;

use Carbon\CarbonImmutable;

/**
 * A location's holiday hours (S4.19): dated entries that win over the weekly
 * hours. Each is {date: Y-m-d, closed: bool, open?: HH:MM, close?: HH:MM};
 * at most MAX entries, one per date, sorted by date. New dates must fall from
 * today to a year ahead (Lagos); entries already past are dropped when one is
 * added.
 */
final readonly class HolidayHours
{
    public const int MAX = 60;

    /**
     * @param  list<array{date: string, closed: bool, open?: string, close?: string}>  $entries
     */
    private function __construct(private array $entries) {}

    /**
     * Reads stored entries (the shape is checked; the date range is checked only when adding).
     *
     * @param  array<array-key, mixed>  $input
     *
     * @throws InvalidHours
     */
    public static function fromArray(array $input): self
    {
        $entries = [];
        foreach ($input as $item) {
            if (! is_array($item)) {
                throw new InvalidHours(InvalidHours::DATE, 'date');
            }
            $entry = self::entry($item['date'] ?? null, (bool) ($item['closed'] ?? false), $item['open'] ?? null, $item['close'] ?? null);
            if (isset($entries[$entry['date']])) {
                throw new InvalidHours(InvalidHours::TAKEN, 'date');
            }
            $entries[$entry['date']] = $entry;
        }
        if (count($entries) > self::MAX) {
            throw new InvalidHours(InvalidHours::MAX, 'date');
        }
        ksort($entries);

        return new self(array_values($entries));
    }

    /**
     * @return list<array{date: string, closed: bool, open?: string, close?: string}>
     */
    public function toArray(): array
    {
        return $this->entries;
    }

    /**
     * @return array{date: string, closed: bool, open?: string, close?: string}|null
     */
    public function forDate(string $date): ?array
    {
        foreach ($this->entries as $entry) {
            if ($entry['date'] === $date) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * A copy with one more entry.
     *
     * @throws InvalidHours `date` (not a date, out of range, taken, too many), `open` or `close`
     */
    public function add(mixed $date, bool $closed, mixed $open = null, mixed $close = null, ?CarbonImmutable $today = null): self
    {
        $entry = self::entry($date, $closed, $open, $close);
        $today = ($today ?? CarbonImmutable::now(OpeningHours::TIMEZONE))->setTimezone(OpeningHours::TIMEZONE)->startOfDay();
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $entry['date'], OpeningHours::TIMEZONE);
        if (! $day instanceof CarbonImmutable || $day->lt($today) || $day->gt($today->addYearNoOverflow())) {
            throw new InvalidHours(InvalidHours::RANGE, 'date');
        }
        if ($this->forDate($entry['date']) !== null) {
            throw new InvalidHours(InvalidHours::TAKEN, 'date');
        }

        $kept = array_values(array_filter($this->entries, fn (array $e): bool => $e['date'] >= $today->toDateString()));
        if (count($kept) >= self::MAX) {
            throw new InvalidHours(InvalidHours::MAX, 'date');
        }
        $kept[] = $entry;
        usort($kept, fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

        return new self($kept);
    }

    /**
     * A copy without the entry for a date (unchanged when there is none).
     */
    public function remove(string $date): self
    {
        return new self(array_values(array_filter($this->entries, fn (array $e): bool => $e['date'] !== $date)));
    }

    /**
     * @return array{date: string, closed: bool, open?: string, close?: string}
     *
     * @throws InvalidHours
     */
    private static function entry(mixed $date, bool $closed, mixed $open, mixed $close): array
    {
        if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new InvalidHours(InvalidHours::DATE, 'date');
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        if (! checkdate($m, $d, $y)) {
            throw new InvalidHours(InvalidHours::DATE, 'date');
        }
        if ($closed) {
            return ['date' => $date, 'closed' => true];
        }
        if (! OpeningHours::isTime($open)) {
            throw new InvalidHours(InvalidHours::TIME, 'open');
        }
        if (! OpeningHours::isTime($close)) {
            throw new InvalidHours(InvalidHours::TIME, 'close');
        }
        /** @var string $open */
        /** @var string $close */
        if ($close <= $open) {
            throw new InvalidHours(InvalidHours::ORDER, 'close');
        }

        return ['date' => $date, 'closed' => false, 'open' => $open, 'close' => $close];
    }
}
