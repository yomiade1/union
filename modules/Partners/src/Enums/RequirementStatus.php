<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Where one checklist task stands for a partner (S4.10, ADR-039). Written only
 * by SetRequirementStatus (and the actions that save a task's value).
 */
enum RequirementStatus: string
{
    case Missing = 'missing';
    case Submitted = 'submitted';
    case Passed = 'passed';
    case Failed = 'failed';
    case Expired = 'expired';
    case Waived = 'waived';

    /** Done for the checklist: sent, passed or waived. */
    public function isDone(): bool
    {
        return in_array($this, [self::Submitted, self::Passed, self::Waived], true);
    }

    /** A decision by staff or a check. */
    public function isDecision(): bool
    {
        return in_array($this, [self::Passed, self::Failed, self::Waived, self::Expired], true);
    }

    public function label(): string
    {
        return (string) __('partners.requirement_status.'.$this->value);
    }
}
