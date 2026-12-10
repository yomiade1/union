<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * How a review round ended (S5.01, ADR-046).
 */
enum ReviewDecision: string
{
    case Approved = 'approved';
    case ChangesRequested = 'changes_requested';
    case Rejected = 'rejected';

    public function label(): string
    {
        return (string) __('partners.review.decisions.'.$this->value);
    }
}
