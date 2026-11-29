<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

/**
 * The one role name code may know: Owner always holds every permission
 * (permissions:sync). Everything else is checked by permission, never by role.
 */
final class Roles
{
    public const string OWNER = 'Owner';

    public const string GUARD = 'web';
}
