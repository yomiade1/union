<?php

declare(strict_types=1);

namespace App\Support\Settings;

use Modules\Identity\Models\User;

/**
 * A setting level that decides itself who may change settings at it (an
 * organisation: a role held there or above). Levels without it use the
 * platform permission check.
 */
interface ScopeAuthorisation
{
    public function userMay(User $user, string $permission): bool;
}
