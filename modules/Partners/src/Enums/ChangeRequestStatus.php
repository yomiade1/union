<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * Where a change request after going live is (S5.07, ADR-047).
 */
enum ChangeRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return (string) __('partners.changes.status.'.$this->value);
    }
}
