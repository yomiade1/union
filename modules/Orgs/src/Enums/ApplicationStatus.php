<?php

declare(strict_types=1);

namespace Modules\Orgs\Enums;

/**
 * Where a union's application is: waiting for a reviewer, or decided.
 */
enum ApplicationStatus: string
{
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return (string) __('orgs.applications.statuses.'.$this->value);
    }

    public function colour(): string
    {
        return match ($this) {
            self::Submitted => 'warning',
            self::Approved => 'success',
            self::Rejected => 'gray',
        };
    }
}
