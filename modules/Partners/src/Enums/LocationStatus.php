<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

enum LocationStatus: string
{
    case Active = 'active';
    case Closed = 'closed';
    /** A live partner's location in a new state, waiting for a change request (S5.07); members never see it. */
    case Pending = 'pending';

    public function label(): string
    {
        return (string) __('partners.location_status.'.$this->value);
    }
}
