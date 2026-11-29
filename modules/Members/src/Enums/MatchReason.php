<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * Why the matcher gave its outcome (ADR-031). Shown to union staff, never to
 * the person: an automatic outcome must not say whether a staff number is on
 * the list.
 */
enum MatchReason: string
{
    case Matched = 'matched';
    case SurnameClose = 'surname_close';
    case SurnameMismatch = 'surname_mismatch';
    case FirstNameMismatch = 'first_name_mismatch';
    case BranchMismatch = 'branch_mismatch';
    case NotOnList = 'not_on_list';
    case NoList = 'no_list';
    case StaffNoInUse = 'staff_no_in_use';
    case RetiredOnList = 'retired_on_list';
    case Payslip = 'payslip';
    case RecheckDue = 'recheck_due';
    case NotOnNewList = 'not_on_new_list';
}
