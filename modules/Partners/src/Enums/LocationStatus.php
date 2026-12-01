<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

enum LocationStatus: string
{
    case Active = 'active';
    case Closed = 'closed';

    public function label(): string
    {
        return (string) __('partners.location_status.'.$this->value);
    }
}
