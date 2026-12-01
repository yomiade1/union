<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * What was wrong with a list row, or with the whole list (`failure`). Stored by
 * name only: a cell value never goes into errors, logs or the audit log.
 */
enum ListProblem: string
{
    case StaffNoMissing = 'staff_no_missing';
    case StaffNoInvalid = 'staff_no_invalid';
    case StaffNoDuplicate = 'staff_no_duplicate';
    case SurnameMissing = 'surname_missing';
    case TooManyRows = 'too_many_rows';
    case Unreadable = 'unreadable';

    /**
     * The words for a row problem in the report (members.lists.problems.*).
     */
    public function label(): string
    {
        return __('members.lists.problems.'.$this->value);
    }

    /**
     * Why a whole list failed (members.lists.failed.*); :max is the row limit.
     */
    public function failureMessage(int $maxRows): string
    {
        return __('members.lists.failed.'.$this->value, ['max' => number_format($maxRows)]);
    }
}
