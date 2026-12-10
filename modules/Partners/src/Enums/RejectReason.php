<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Why a partner was not accepted (S5.01, ADR-046), shown to the partner.
 */
enum RejectReason: string
{
    case NotEligible = 'not_eligible';
    case CouldNotConfirm = 'could_not_confirm';
    case Restricted = 'restricted';
    case Duplicate = 'duplicate';
    case Incomplete = 'incomplete';
    case Other = 'other';

    public function label(): string
    {
        return (string) __('partners.review.reasons.'.$this->value);
    }
}
