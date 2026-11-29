<?php

declare(strict_types=1);

namespace Modules\Orgs\Exceptions;

use InvalidArgumentException;
use Modules\Orgs\Enums\OrganisationType;

/**
 * The parent cannot hold an organisation of this type (OrganisationType::allowedParents()).
 */
final class InvalidOrganisationParent extends InvalidArgumentException
{
    public static function for(OrganisationType $type, ?OrganisationType $parent): self
    {
        return new self("A [{$type->value}] cannot sit under [".($parent->value ?? 'the top').'].');
    }
}
