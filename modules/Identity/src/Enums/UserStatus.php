<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum UserStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Suspended = 'suspended';
    case Deleted = 'deleted';
}
