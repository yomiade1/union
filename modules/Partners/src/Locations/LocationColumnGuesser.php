<?php

declare(strict_types=1);

namespace Modules\Partners\Locations;

use Modules\Partners\Enums\LocationField;

/**
 * Guesses which column of an import file holds each location detail from
 * the header names (S4.21). Case and punctuation are ignored, and a header
 * is used for one field at most, the first field that names it.
 */
final class LocationColumnGuesser
{
    /** @var array<string, list<string>> */
    public const array NAMES = [
        'name' => ['name', 'location', 'branch', 'shop'],
        'address' => ['address', 'street'],
        'state' => ['state'],
        'lga' => ['lga', 'local government'],
        'brand' => ['brand'],
        'phone' => ['phone', 'telephone'],
        'latitude' => ['lat', 'latitude'],
        'longitude' => ['lng', 'lon', 'longitude'],
        'hours' => ['hours', 'opening hours'],
        'reference' => ['ref', 'reference', 'code', 'id'],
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

        foreach (LocationField::cases() as $field) {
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
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($header)));
    }

    /**
     * Whether the header is one of the names, or holds one as whole words.
     *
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
