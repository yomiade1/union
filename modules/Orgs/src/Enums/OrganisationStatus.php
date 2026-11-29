<?php

declare(strict_types=1);

namespace Modules\Orgs\Enums;

/**
 * Onboarding until the agreement is accepted (S2.11); suspended blocks the
 * organisation and everything under it.
 */
enum OrganisationStatus: string
{
    case Onboarding = 'onboarding';
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return (string) __('orgs.statuses.'.$this->value);
    }

    public function colour(): string
    {
        return match ($this) {
            self::Onboarding => 'warning',
            self::Active => 'success',
            self::Suspended => 'danger',
        };
    }
}
