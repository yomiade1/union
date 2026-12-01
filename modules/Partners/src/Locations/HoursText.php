<?php

declare(strict_types=1);

namespace Modules\Partners\Locations;

use InvalidArgumentException;

/**
 * Weekly opening hours written as one line of text, as import and export
 * files hold them (S4.21): "Mon-Fri 08:00-18:00; Sat 09:00-14:00; Sun closed".
 * Parts are split by semicolons or new lines; each names a day or a range of
 * days (Mon-Fri, Monday to Friday) and then "closed" or one span. Times are
 * 24-hour (08:00, 8:00) or 12-hour (8am, 8:30 pm, 12pm is noon). Days not
 * named are closed; empty text is closed every day. The same rules as
 * OpeningHours apply (one span a day, closing after opening). The day names
 * are part of the file format, so they are English in every language.
 */
final class HoursText
{
    /** @var array<string, string> name => day */
    private const array NAMES = [
        'mon' => 'mon', 'monday' => 'mon',
        'tue' => 'tue', 'tues' => 'tue', 'tuesday' => 'tue',
        'wed' => 'wed', 'weds' => 'wed', 'wednesday' => 'wed',
        'thu' => 'thu', 'thur' => 'thu', 'thurs' => 'thu', 'thursday' => 'thu',
        'fri' => 'fri', 'friday' => 'fri',
        'sat' => 'sat', 'saturday' => 'sat',
        'sun' => 'sun', 'sunday' => 'sun',
    ];

    /** The day abbreviations format() writes, in OpeningHours::DAYS order. */
    private const array SHORT = ['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun'];

    private const string TIME = '(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm)?';

    /**
     * @return array<string, list<array{0: string, 1: string}>> every day of OpeningHours::DAYS, as OpeningHours stores them
     *
     * @throws InvalidArgumentException when the text cannot be read
     */
    public static function parse(string $text): array
    {
        $days = [];
        foreach (preg_split('/[;\r\n]+/', $text) ?: [] as $part) {
            $part = trim(mb_strtolower($part));
            if ($part === '') {
                continue;
            }
            if (preg_match('/^([a-z]+)(?:\s*(?:-|–|—|to)\s*([a-z]+))?\s+(.+)$/u', $part, $m) !== 1) {
                throw new InvalidArgumentException('Hours part not understood.');
            }
            $span = self::span(trim($m[3]));
            foreach (self::range($m[1], $m[2]) as $day) {
                if (array_key_exists($day, $days)) {
                    throw new InvalidArgumentException('A day is named twice.');
                }
                $days[$day] = $span === null ? [] : [$span];
            }
        }

        try {
            return OpeningHours::fromArray($days)->toArray();
        } catch (InvalidHours $e) {
            throw new InvalidArgumentException('Hours refused: '.$e->reason, 0, $e);
        }
    }

    /**
     * One line for a week, days side by side with the same hours grouped:
     * "Mon-Fri 08:00-18:00; Sat 09:00-14:00; Sun closed". parse() reads it back.
     *
     * @param  array<array-key, mixed>  $hours  as OpeningHours stores them
     */
    public static function format(array $hours): string
    {
        try {
            $week = OpeningHours::fromArray($hours);
        } catch (InvalidHours) {
            return '';
        }

        /** @var list<array{days: list<string>, span: array{0: string, 1: string}|null}> $groups */
        $groups = [];
        foreach (OpeningHours::DAYS as $day) {
            $span = $week->span($day);
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last]['span'] === $span) {
                $groups[$last]['days'][] = $day;

                continue;
            }
            $groups[] = ['days' => [$day], 'span' => $span];
        }

        $parts = [];
        foreach ($groups as $group) {
            $first = self::SHORT[$group['days'][0]];
            $days = count($group['days']) === 1 ? $first : $first.'-'.self::SHORT[$group['days'][count($group['days']) - 1]];
            $parts[] = $days.' '.($group['span'] === null ? 'closed' : $group['span'][0].'-'.$group['span'][1]);
        }

        return implode('; ', $parts);
    }

    /**
     * The days from $from to $to (inclusive, Monday first), or just $from.
     *
     * @return list<string>
     */
    private static function range(string $from, string $to): array
    {
        $first = self::NAMES[$from] ?? throw new InvalidArgumentException('Not a day.');
        if ($to === '') {
            return [$first];
        }
        $last = self::NAMES[$to] ?? throw new InvalidArgumentException('Not a day.');
        $start = (int) array_search($first, OpeningHours::DAYS, true);
        $end = (int) array_search($last, OpeningHours::DAYS, true);
        if ($end < $start) {
            throw new InvalidArgumentException('A day range runs backwards.');
        }

        return array_slice(OpeningHours::DAYS, $start, $end - $start + 1);
    }

    /**
     * "closed" => null, or [open, close] in HH:MM.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function span(string $text): ?array
    {
        if ($text === 'closed') {
            return null;
        }
        if (preg_match('/^'.self::TIME.'\s*(?:-|–|—|to)\s*'.self::TIME.'$/u', $text, $m) !== 1) {
            throw new InvalidArgumentException('Hours not understood.');
        }

        return [self::time($m[1], $m[2], $m[3]), self::time($m[4], $m[5] ?? '', $m[6] ?? '')];
    }

    private static function time(string $hour, string $minute, string $meridiem): string
    {
        $h = (int) $hour;
        $min = $minute === '' ? 0 : (int) $minute;
        if ($meridiem !== '') {
            if ($h < 1 || $h > 12) {
                throw new InvalidArgumentException('Not a 12-hour time.');
            }
            $h = $h % 12 + ($meridiem === 'pm' ? 12 : 0);
        }
        if ($h > 23 || $min > 59) {
            throw new InvalidArgumentException('Not a time.');
        }

        return sprintf('%02d:%02d', $h, $min);
    }
}
