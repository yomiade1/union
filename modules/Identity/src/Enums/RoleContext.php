<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

use Spatie\Permission\Models\Role;

/**
 * What a role is used for (roles.context, ADR-028). Organisation roles are held
 * in one organisation; platform roles only ever count with no organisation.
 */
enum RoleContext: string
{
    case Platform = 'platform';
    case Organisation = 'organisation';
    case Partner = 'partner';

    public static function of(Role $role): self
    {
        $value = $role->getAttribute('context');

        return is_string($value) ? (self::tryFrom($value) ?? self::Platform) : self::Platform;
    }
}
