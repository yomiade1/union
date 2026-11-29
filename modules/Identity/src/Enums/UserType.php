<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum UserType: string
{
    case Staff = 'staff';
    case Member = 'member';
    case Partner = 'partner';
    case Union = 'union';
}
