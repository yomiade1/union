<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * What a person asked for (S3.20, ADR-036). Exports and deletions run by themselves; corrections are answered by staff.
 */
enum DataRequestType: string
{
    case Export = 'export';
    case Delete = 'delete';
    case Correct = 'correct';

    public function label(): string
    {
        return (string) __('members.data_requests.type.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
