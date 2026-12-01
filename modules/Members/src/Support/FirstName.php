<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Modules\Identity\Models\User;

/**
 * The first word of a person's name (Home greeting, family texts), or null when they gave none.
 */
final class FirstName
{
    public static function of(User $user): ?string
    {
        $name = trim((string) $user->name);

        return $name === '' ? null : (preg_split('/\s+/u', $name, 2) ?: [$name])[0];
    }
}
