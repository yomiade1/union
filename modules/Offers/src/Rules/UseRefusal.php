<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

/**
 * Why a person cannot use a deal here and now (S5.11): copy under
 * offers.refusals.member.* and offers.refusals.cashier.*.
 */
enum UseRefusal: string
{
    case NotMember = 'not_member';
    case Pending = 'pending';
    case NotLive = 'not_live';
    case NotStarted = 'not_started';
    case Ended = 'ended';
    case NotHere = 'not_here';
    case ClosedNow = 'closed_now';
    case MemberLimit = 'member_limit';
    case DayLimit = 'day_limit';
    case TotalLimit = 'total_limit';
    case BudgetReached = 'budget_reached';

    public function memberText(): string
    {
        return (string) __('offers.refusals.member.'.$this->value);
    }

    public function cashierText(): string
    {
        return (string) __('offers.refusals.cashier.'.$this->value);
    }
}
