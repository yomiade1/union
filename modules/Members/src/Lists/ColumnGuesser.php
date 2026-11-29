<?php

declare(strict_types=1);

namespace Modules\Members\Lists;

use Modules\Members\Enums\ListField;

/**
 * Guesses which column holds each list field from the header names. Case and
 * punctuation are ignored; a header is used for one field at most.
 */
final class ColumnGuesser
{
    /** @var array<string, list<string>> */
    public const array NAMES = [
        'staff_no' => ['staff no', 'staff number', 'ippis', 'psn', 'employee no', 'file no'],
        'surname' => ['surname', 'last name', 'family name'],
        'first_name' => ['first name', 'other names', 'given name', 'forenames'],
        'branch' => ['branch', 'station', 'location', 'lga'],
        'status' => ['status', 'category'],
    ];

    /**
     * @param  list<string>  $headers
     * @return array<string, int|null> field value => column index
     */
    public static function guess(array $headers): array
    {
        $normal = array_map(self::normalise(...), $headers);
        $used = [];
        $guesses = [];

        foreach (ListField::cases() as $field) {
            $guesses[$field->value] = null;
            foreach ($normal as $index => $header) {
                if (isset($used[$index]) || ! self::names($header, self::NAMES[$field->value])) {
                    continue;
                }
                $guesses[$field->value] = $index;
                $used[$index] = true;

                break;
            }
        }

        return $guesses;
    }

    private static function normalise(string $header): string
    {
        $header = mb_strtolower($header);
        $header = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $header);

        return trim($header);
    }

    /**
     * @param  list<string>  $names
     */
    private static function names(string $header, array $names): bool
    {
        foreach ($names as $name) {
            if (preg_match('/(^| )'.preg_quote($name, '/').'( |$)/', $header) === 1) {
                return true;
            }
        }

        return false;
    }
}
