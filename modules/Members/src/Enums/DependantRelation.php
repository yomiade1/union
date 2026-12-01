<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * Who a family member is to the member (S3.18).
 */
enum DependantRelation: string
{
    case Spouse = 'spouse';
    case Child = 'child';
    case Parent = 'parent';
    case Other = 'other';

    public function label(): string
    {
        return (string) __('members.family.relations.'.$this->value);
    }

    /**
     * @return array<string, string> value => label, in form order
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
