<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * A person's place at a partner: active, or removed (the row is kept, so
 * adding them again reactivates it).
 */
enum PartnerUserStatus: string
{
    case Active = 'active';
    case Removed = 'removed';
}
