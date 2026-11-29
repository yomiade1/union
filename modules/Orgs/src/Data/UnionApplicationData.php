<?php

declare(strict_types=1);

namespace Modules\Orgs\Data;

/**
 * What a union fills in on the public application form (already validated).
 */
final readonly class UnionApplicationData
{
    public function __construct(
        public string $name,
        public string $state,
        public string $contactName,
        public string $contactEmail,
        public ?string $shortName = null,
        public ?int $membersEstimate = null,
        public ?string $contactTitle = null,
        public ?string $contactPhoneE164 = null,
        public ?string $message = null,
    ) {}
}
