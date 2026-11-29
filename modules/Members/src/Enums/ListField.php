<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * The columns a member list can be mapped to. Staff number and surname are needed.
 */
enum ListField: string
{
    case StaffNo = 'staff_no';
    case Surname = 'surname';
    case FirstName = 'first_name';
    case Branch = 'branch';
    case Status = 'status';

    public function required(): bool
    {
        return $this === self::StaffNo || $this === self::Surname;
    }

    public function label(): string
    {
        return __('members.lists.fields.'.$this->value);
    }
}
