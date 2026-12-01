<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * A request to join a partner's team (S4.07): waiting for an owner, approved
 * (the person was invited) or declined.
 */
enum AccessRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
}
