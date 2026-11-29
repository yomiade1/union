<?php

declare(strict_types=1);

namespace Modules\Orgs\Support;

/**
 * The 36 states and the Federal Capital Territory, by ISO 3166-2:NG code.
 * Names are in orgs.states.{code}.
 */
final class NigerianStates
{
    public const array CODES = [
        'AB', 'AD', 'AK', 'AN', 'BA', 'BY', 'BE', 'BO', 'CR', 'DE', 'EB', 'ED', 'EK', 'EN', 'FC', 'GO', 'IM', 'JI', 'KD',
        'KN', 'KT', 'KE', 'KO', 'KW', 'LA', 'NA', 'NI', 'OG', 'ON', 'OS', 'OY', 'PL', 'RI', 'SO', 'TA', 'YO', 'ZA',
    ];

    public static function name(string $code): string
    {
        return (string) __('orgs.states.'.$code);
    }

    /**
     * Code => name, sorted by name.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::CODES as $code) {
            $options[$code] = self::name($code);
        }
        asort($options);

        return $options;
    }
}
