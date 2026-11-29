<?php

declare(strict_types=1);

namespace Modules\Orgs\Data;

use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;

/**
 * What a person fills in for an organisation. UpdateOrganisation ignores type and parent.
 */
final readonly class OrganisationData
{
    public function __construct(
        public OrganisationType $type,
        public string $name,
        public ?Organisation $parent = null,
        public ?string $shortName = null,
        public ?string $slug = null,
        public ?string $state = null,
        public ?string $lga = null,
    ) {}
}
